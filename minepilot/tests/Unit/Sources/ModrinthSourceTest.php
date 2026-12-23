<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Request;
use MinePilot\Exceptions\WebFetchFailed;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\ModrinthSource;
use MinePilot\Sources\SourceHttp;

final class ModrinthSourceTest extends SourceTestCase
{
    private function source(): ModrinthSource
    {
        return new ModrinthSource(new SourceHttp(), $this->guard());
    }

    public function test_search_sends_user_agent_and_facets_and_maps_hits(): void
    {
        Http::fake(['api.modrinth.com/v2/search*' => Http::response(['hits' => [
            ['project_id' => 'AANobbMI', 'slug' => 'sodium', 'title' => 'Sodium', 'description' => 'Fast', 'author' => 'jellysquid3', 'downloads' => 42],
            ['title' => 'no id'],
        ]])]);

        $results = $this->source()->search('sodium', new ContentFilter('1.20.4', ['fabric']));

        $this->assertCount(1, $results);
        $this->assertSame('AANobbMI', $results[0]->projectId);
        $this->assertSame('modrinth', $results[0]->sourceKey);
        $this->assertSame('https://modrinth.com/project/sodium', $results[0]->url);
        $this->assertSame(42, $results[0]->downloads);
        Http::assertSent(function (Request $r): bool {
            return str_contains($r->header('User-Agent')[0], 'MinePilot')
                && str_contains(urldecode($r->url()), 'facets=[["versions:1.20.4"],["categories:fabric"]]');
        });
    }

    public function test_versions_maps_primary_file_and_hashes(): void
    {
        Http::fake(['api.modrinth.com/v2/project/*/version*' => Http::response([[
            'id' => 'v1', 'name' => 'Sodium 0.5', 'author_id' => 'u1', 'game_versions' => ['1.20.4'], 'loaders' => ['fabric', 'quilt'],
            'files' => [
                ['primary' => false, 'filename' => 'other.jar', 'url' => 'https://cdn.modrinth.com/o.jar', 'hashes' => []],
                ['primary' => true, 'filename' => 'sodium.jar', 'url' => 'https://cdn.modrinth.com/s.jar', 'hashes' => ['sha1' => 'aa', 'sha512' => 'bb']],
            ],
        ]])]);

        $versions = $this->source()->versions('AANobbMI', new ContentFilter('1.20.4', ['fabric']));

        $this->assertCount(1, $versions);
        $this->assertSame('sodium.jar', $versions[0]->fileName);
        $this->assertSame('https://cdn.modrinth.com/s.jar', $versions[0]->downloadUrl);
        $this->assertSame(['aa', 'bb'], [$versions[0]->sha1, $versions[0]->sha512]);
        $this->assertSame(['fabric', 'quilt'], $versions[0]->loaders);
        $this->assertTrue($versions[0]->trusted);
        $this->assertFalse($versions[0]->manualDownloadRequired);
        Http::assertSent(fn (Request $r): bool => str_contains(urldecode($r->url()), 'loaders=["fabric"]') && str_contains(urldecode($r->url()), 'game_versions=["1.20.4"]'));
    }

    public function test_private_download_url_is_never_returned_as_installable(): void
    {
        Http::fake(['api.modrinth.com/v2/project/*' => Http::response([[
            'id' => 'v1', 'name' => 'x', 'game_versions' => [], 'loaders' => [],
            'files' => [['primary' => true, 'filename' => 'x.jar', 'url' => 'http://internal.example.com/x.jar', 'hashes' => []]],
        ]])]);

        $versions = $this->source()->versions('p', new ContentFilter());

        $this->assertSame('', $versions[0]->downloadUrl);
        $this->assertTrue($versions[0]->manualDownloadRequired);
    }

    public function test_path_traversal_file_names_are_dropped(): void
    {
        Http::fake(['api.modrinth.com/v2/project/*' => Http::response([[
            'id' => 'v1', 'name' => 'x', 'files' => [['primary' => true, 'filename' => '../../evil.jar', 'url' => 'https://cdn.modrinth.com/x.jar', 'hashes' => []]],
        ]])]);

        $this->assertSame([], $this->source()->versions('p', new ContentFilter()));
    }

    public function test_dependencies_keep_only_required_and_optional(): void
    {
        Http::fake([
            'api.modrinth.com/v2/project/*' => Http::response([[
                'id' => 'v1', 'name' => 'x', 'files' => [['primary' => true, 'filename' => 'x.jar', 'url' => 'https://cdn.modrinth.com/x.jar', 'hashes' => []]],
            ]]),
            'api.modrinth.com/v2/version/v1' => Http::response(['dependencies' => [
                ['project_id' => 'API', 'version_id' => null, 'dependency_type' => 'required'],
                ['project_id' => 'OPT', 'dependency_type' => 'optional'],
                ['project_id' => 'BAD', 'dependency_type' => 'incompatible'],
                ['project_id' => 'EMB', 'dependency_type' => 'embedded'],
            ]]),
        ]);
        $source = $this->source();

        $dependencies = $source->dependencies($source->versions('p', new ContentFilter())[0]);

        $this->assertSame(['API', 'OPT'], array_map(fn ($d) => $d->projectId, $dependencies));
        $this->assertTrue($dependencies[0]->required);
        $this->assertFalse($dependencies[1]->required);
    }

    public function test_an_unknown_project_is_empty_but_an_outage_is_reported(): void
    {
        Http::fakeSequence()->push('', 404)->push('slow down', 429);

        $this->assertSame([], $this->source()->versions('x', new ContentFilter()));
        $this->expectException(WebFetchFailed::class);
        $this->source()->search('x', new ContentFilter());
    }
}
