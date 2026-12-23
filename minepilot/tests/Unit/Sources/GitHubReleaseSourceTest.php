<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\GitHubReleaseSource;
use MinePilot\Sources\SourceHttp;

final class GitHubReleaseSourceTest extends SourceTestCase
{
    private function source(): GitHubReleaseSource
    {
        return new GitHubReleaseSource(new SourceHttp(), $this->guard());
    }

    public function test_search_only_accepts_owner_repo(): void
    {
        Http::fake(['api.github.com/repos/o/r' => Http::response(['full_name' => 'o/r', 'name' => 'r', 'description' => 'd', 'owner' => ['login' => 'o'], 'html_url' => 'https://github.com/o/r'])]);

        $this->assertSame([], $this->source()->search('just words', new ContentFilter()));
        $this->assertSame([], $this->source()->search('../../etc', new ContentFilter()));
        $results = $this->source()->search('o/r', new ContentFilter());

        $this->assertSame('o/r', $results[0]->projectId);
        $this->assertSame('o', $results[0]->author);
        Http::assertSent(fn (Request $r): bool => $r->header('X-GitHub-Api-Version') !== [] && $r->header('Accept') === ['application/vnd.github+json']);
    }

    public function test_versions_use_assets_of_stable_releases_with_sha256_and_are_untrusted(): void
    {
        Http::fake(['api.github.com/repos/o/r/releases*' => Http::response([
            ['tag_name' => 'v1', 'name' => 'One', 'draft' => false, 'prerelease' => false, 'author' => ['login' => 'o'], 'assets' => [
                ['id' => 1, 'name' => 'plugin.jar', 'browser_download_url' => 'https://github.com/o/r/releases/download/v1/plugin.jar', 'digest' => 'sha256:deadbeef'],
                ['id' => 2, 'name' => 'notes.txt', 'browser_download_url' => 'https://github.com/o/r/releases/download/v1/notes.txt'],
            ]],
            ['tag_name' => 'v2-rc', 'prerelease' => true, 'assets' => [['id' => 3, 'name' => 'rc.jar', 'browser_download_url' => 'https://github.com/x.jar']]],
            ['tag_name' => 'v0', 'draft' => true, 'assets' => [['id' => 4, 'name' => 'd.jar', 'browser_download_url' => 'https://github.com/y.jar']]],
        ])]);

        $versions = $this->source()->versions('o/r', new ContentFilter());

        $this->assertCount(1, $versions);
        $this->assertSame('plugin.jar', $versions[0]->fileName);
        $this->assertSame('deadbeef', $versions[0]->sha256);
        $this->assertFalse($versions[0]->trusted);
        $this->assertSame([], $versions[0]->gameVersions);
        $this->assertSame([], $versions[0]->loaders);
    }
}
