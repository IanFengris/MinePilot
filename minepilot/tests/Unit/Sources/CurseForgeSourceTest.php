<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MinePilot\Sources\CurseForgeSource;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\SourceHttp;

final class CurseForgeSourceTest extends SourceTestCase
{
    private function source(?string $key = 'secret-key'): CurseForgeSource
    {
        return new CurseForgeSource(new SourceHttp(), $this->guard(), $key);
    }

    private function file(int $id, ?string $url): array
    {
        return [
            'id' => $id, 'displayName' => 'Thing 1.0', 'fileName' => "thing-$id.jar", 'downloadUrl' => $url,
            'hashes' => [['value' => 'md5md5', 'algo' => 2], ['value' => 'sha1sha1', 'algo' => 1]],
            'gameVersions' => ['1.20.4', 'Fabric', 'Java 17'],
            'dependencies' => [['modId' => 306612, 'relationType' => 3], ['modId' => 5, 'relationType' => 2], ['modId' => 6, 'relationType' => 5]],
        ];
    }

    public function test_without_api_key_nothing_is_requested(): void
    {
        Http::fake();

        $this->assertSame([], $this->source(null)->search('x', new ContentFilter()));
        $this->assertSame([], $this->source('')->versions('1', new ContentFilter()));
        Http::assertNothingSent();
    }

    public function test_search_sends_key_header_and_marks_disallowed_mods_manual(): void
    {
        Http::fake(['api.curseforge.com/v1/mods/search*' => Http::response(['data' => [
            ['id' => 1, 'name' => 'Open', 'summary' => 's', 'authors' => [['name' => 'a']], 'downloadCount' => 9, 'allowModDistribution' => true, 'links' => ['websiteUrl' => 'https://www.curseforge.com/minecraft/mc-mods/open']],
            ['id' => 2, 'name' => 'Closed', 'summary' => 's', 'authors' => [], 'downloadCount' => 1, 'allowModDistribution' => false],
        ]])]);

        $results = $this->source()->search('thing', new ContentFilter('1.20.4', ['fabric']));

        $this->assertFalse($results[0]->manualDownloadRequired);
        $this->assertTrue($results[1]->manualDownloadRequired);
        $this->assertSame('a', $results[0]->author);
        Http::assertSent(fn (Request $r): bool => $r->header('x-api-key') === ['secret-key']
            && str_contains($r->url(), 'gameId=432') && str_contains($r->url(), 'modLoaderType=4') && str_contains($r->url(), 'classId=6'));
    }

    public function test_versions_split_loader_names_and_flag_null_download_url(): void
    {
        Http::fake([
            'api.curseforge.com/v1/mods/7/files*' => Http::response(['data' => [
                $this->file(11, 'https://edge.forgecdn.net/files/thing-11.jar'),
                $this->file(12, null),
            ]]),
            'api.curseforge.com/v1/mods/7' => Http::response(['data' => ['id' => 7, 'authors' => [['name' => 'bob']], 'allowModDistribution' => true]]),
        ]);

        $versions = $this->source()->versions('7', new ContentFilter());

        $this->assertSame('7:11', $versions[0]->id);
        $this->assertSame(['1.20.4'], $versions[0]->gameVersions);
        $this->assertSame(['fabric'], $versions[0]->loaders);
        $this->assertSame('sha1sha1', $versions[0]->sha1);
        $this->assertSame('bob', $versions[0]->author);
        $this->assertFalse($versions[0]->manualDownloadRequired);
        $this->assertSame('', $versions[1]->downloadUrl);
        $this->assertTrue($versions[1]->manualDownloadRequired);
    }

    public function test_mod_that_disallows_distribution_is_manual_even_with_a_url(): void
    {
        Http::fake([
            'api.curseforge.com/v1/mods/7/files*' => Http::response(['data' => [$this->file(11, 'https://edge.forgecdn.net/f.jar')]]),
            'api.curseforge.com/v1/mods/7' => Http::response(['data' => ['id' => 7, 'allowModDistribution' => false]]),
        ]);

        $version = $this->source()->versions('7', new ContentFilter())[0];

        $this->assertSame('', $version->downloadUrl);
        $this->assertTrue($version->manualDownloadRequired);
    }

    public function test_dependencies_use_required_and_optional_relations(): void
    {
        Http::fake(['api.curseforge.com/v1/mods/7/files/11' => Http::response(['data' => $this->file(11, null)])]);
        $version = new \MinePilot\Sources\Dto\ContentVersion('7:11', 'n', 'f.jar', '', null, null, [], [], 'a', 'curseforge', true);

        $dependencies = $this->source()->dependencies($version);

        $this->assertSame(['306612', '5'], array_map(fn ($d) => $d->projectId, $dependencies));
        $this->assertTrue($dependencies[0]->required);
        $this->assertFalse($dependencies[1]->required);
    }
}
