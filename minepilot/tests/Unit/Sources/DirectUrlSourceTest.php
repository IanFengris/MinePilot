<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Sources\Contracts\HeadProbe;
use MinePilot\Sources\DirectUrlSource;
use MinePilot\Sources\Dto\ContentFilter;

final class DirectUrlSourceTest extends SourceTestCase
{
    /** @param array{status: int, headers: array<array-key, mixed>}|null $response null makes the probe throw UnsafeUrl */
    private function source(?array $response, ?\Closure $onHead = null): DirectUrlSource
    {
        $probe = new class ($response, $onHead) implements HeadProbe {
            public int $calls = 0;

            public function __construct(private readonly ?array $response, private readonly ?\Closure $onHead)
            {
            }

            public function head(string $url): array
            {
                $this->calls++;
                if ($this->onHead !== null) {
                    ($this->onHead)($url);
                }

                return $this->response ?? throw new UnsafeUrl('blocked');
            }
        };

        return new DirectUrlSource($this->guard(), $probe);
    }

    public function test_file_name_comes_from_the_url_and_version_is_untrusted(): void
    {
        $versions = $this->source(['status' => 200, 'headers' => []])->versions('https://files.example.com/dl/My%20Plugin-1.0.jar', new ContentFilter());

        $this->assertCount(1, $versions);
        $this->assertSame('My Plugin-1.0.jar', $versions[0]->fileName);
        $this->assertFalse($versions[0]->trusted);
        $this->assertSame('direct_url', $versions[0]->sourceKey);
    }

    public function test_content_disposition_wins_over_the_url(): void
    {
        $response = ['status' => 200, 'headers' => ['Content-Disposition' => ['attachment; filename="real-name.jar"']]];

        $versions = $this->source($response)->versions('https://files.example.com/download?id=5', new ContentFilter());

        $this->assertSame('real-name.jar', $versions[0]->fileName);
    }

    public function test_non_jar_names_and_error_statuses_give_nothing(): void
    {
        $this->assertSame([], $this->source(['status' => 200, 'headers' => []])->versions('https://files.example.com/page.html', new ContentFilter()));
        $this->assertSame([], $this->source(['status' => 404, 'headers' => []])->versions('https://files.example.com/a.jar', new ContentFilter()));
    }

    public function test_private_hosts_are_rejected_before_any_request(): void
    {
        $calls = 0;
        $source = $this->source(['status' => 200, 'headers' => []], function () use (&$calls): void {
            $calls++;
        });

        $this->assertSame([], $source->search('http://internal.example.com/a.jar', new ContentFilter()));
        $this->assertSame([], $source->search('http://127.0.0.1/a.jar', new ContentFilter()));
        $this->assertSame(0, $calls);
    }

    public function test_probe_refusal_gives_nothing(): void
    {
        $this->assertSame([], $this->source(null)->search('https://files.example.com/a.jar', new ContentFilter()));
    }
}
