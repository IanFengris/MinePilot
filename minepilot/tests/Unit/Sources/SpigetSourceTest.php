<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use Illuminate\Support\Facades\Http;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\SourceHttp;
use MinePilot\Sources\SpigetSource;

final class SpigetSourceTest extends SourceTestCase
{
    private function source(): SpigetSource
    {
        return new SpigetSource(new SourceHttp(), $this->guard());
    }

    public function test_search_flags_premium_and_external_resources_as_manual(): void
    {
        Http::fake(['api.spiget.org/v2/search/resources/*' => Http::response([
            ['id' => 1, 'name' => 'Free', 'tag' => 'tag', 'author' => ['id' => 9], 'downloads' => 5, 'file' => ['type' => '.jar']],
            ['id' => 2, 'name' => 'Ext', 'tag' => 't', 'author' => ['id' => 9], 'external' => true, 'file' => ['type' => '.external', 'externalUrl' => 'https://x.example']],
            ['id' => 3, 'name' => 'Paid', 'tag' => 't', 'author' => ['id' => 9], 'premium' => true],
        ])]);

        $results = $this->source()->search('essentials', new ContentFilter());

        $this->assertSame([false, true, true], array_map(fn ($r) => $r->manualDownloadRequired, $results));
        $this->assertSame('https://www.spigotmc.org/resources/1/', $results[0]->url);
        $this->assertSame(trans('minepilot::sources.author_user', ['id' => 9]), $results[0]->author);
    }

    public function test_versions_of_a_free_resource_get_a_spiget_download_url(): void
    {
        Http::fake([
            'api.spiget.org/v2/resources/1/versions*' => Http::response([['id' => 77, 'name' => '2.0']]),
            'api.spiget.org/v2/resources/1' => Http::response(['id' => 1, 'name' => 'Free Plugin', 'author' => ['id' => 9], 'testedVersions' => ['1.20'], 'file' => ['type' => '.jar']]),
        ]);

        $versions = $this->source()->versions('1', new ContentFilter());

        $this->assertSame('https://api.spiget.org/v2/resources/1/versions/77/download/proxy', $versions[0]->downloadUrl);
        $this->assertSame('Free-Plugin-2.0.jar', $versions[0]->fileName);
        $this->assertSame(['1.20'], $versions[0]->gameVersions);
        $this->assertSame(['spigot', 'bukkit'], $versions[0]->loaders);
        $this->assertFalse($versions[0]->manualDownloadRequired);
    }

    public function test_versions_of_an_external_resource_have_no_download_url(): void
    {
        Http::fake([
            'api.spiget.org/v2/resources/2/versions*' => Http::response([['id' => 5, 'name' => '1.0']]),
            'api.spiget.org/v2/resources/2' => Http::response(['id' => 2, 'name' => 'Ext', 'external' => true, 'file' => ['type' => '.external']]),
        ]);

        $version = $this->source()->versions('2', new ContentFilter())[0];

        $this->assertSame('', $version->downloadUrl);
        $this->assertTrue($version->manualDownloadRequired);
    }
}
