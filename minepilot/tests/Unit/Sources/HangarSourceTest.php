<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\HangarSource;
use MinePilot\Sources\SourceHttp;

final class HangarSourceTest extends SourceTestCase
{
    private function source(): HangarSource
    {
        return new HangarSource(new SourceHttp(), $this->guard());
    }

    public function test_search_maps_namespace_and_stats(): void
    {
        Http::fake(['hangar.papermc.io/api/v1/projects*' => Http::response(['pagination' => ['count' => 1], 'result' => [
            ['name' => 'Essentials', 'description' => 'd', 'namespace' => ['owner' => 'EssX', 'slug' => 'Essentials'], 'stats' => ['downloads' => 12]],
        ]])]);

        $results = $this->source()->search('ess', new ContentFilter(null, ['paper']));

        $this->assertSame('Essentials', $results[0]->projectId);
        $this->assertSame('EssX', $results[0]->author);
        $this->assertSame('https://hangar.papermc.io/EssX/Essentials', $results[0]->url);
        $this->assertSame(12, $results[0]->downloads);
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'platform=PAPER'));
    }

    public function test_versions_pick_platform_download_and_flag_external_only_downloads(): void
    {
        Http::fake(['hangar.papermc.io/api/v1/projects/Essentials/versions*' => Http::response(['result' => [
            ['name' => '2.20', 'author' => 'EssX', 'platformDependencies' => ['PAPER' => ['1.20', '1.21']], 'downloads' => [
                'PAPER' => ['downloadUrl' => 'https://hangar.papermc.io/api/v1/projects/Essentials/versions/2.20/PAPER/download', 'fileInfo' => ['name' => 'Essentials-2.20.jar', 'sha256Hash' => 'abc']],
            ]],
            ['name' => '2.19', 'downloads' => ['PAPER' => ['externalUrl' => 'https://example.org/e.jar', 'fileInfo' => ['name' => 'Essentials-2.19.jar']]]],
        ]])]);

        $versions = $this->source()->versions('Essentials', new ContentFilter('1.20', ['paper']));

        $this->assertSame('Essentials/2.20', $versions[0]->id);
        $this->assertSame(['paper'], $versions[0]->loaders);
        $this->assertSame(['1.20', '1.21'], $versions[0]->gameVersions);
        $this->assertSame('abc', $versions[0]->sha256);
        $this->assertFalse($versions[0]->manualDownloadRequired);
        $this->assertTrue($versions[1]->manualDownloadRequired);
        $this->assertSame('', $versions[1]->downloadUrl);
    }

    public function test_dependencies_skip_those_without_a_hangar_project(): void
    {
        Http::fake(['hangar.papermc.io/api/v1/projects/Essentials/versions/2.20' => Http::response(['pluginDependencies' => ['PAPER' => [
            ['name' => 'Vault', 'required' => true, 'namespace' => ['owner' => 'a', 'slug' => 'Vault']],
            ['name' => 'External', 'required' => false, 'externalUrl' => 'https://example.org'],
        ]]])]);
        $version = new \MinePilot\Sources\Dto\ContentVersion('Essentials/2.20', '2.20', 'e.jar', '', null, null, [], [], 'a', 'hangar', true);

        $dependencies = $this->source()->dependencies($version);

        $this->assertCount(1, $dependencies);
        $this->assertSame('Vault', $dependencies[0]->projectId);
        $this->assertTrue($dependencies[0]->required);
    }
}
