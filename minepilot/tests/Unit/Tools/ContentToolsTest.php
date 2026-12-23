<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Sources\Contracts\ContentSource;
use MinePilot\Sources\Dto\ContentResult;
use MinePilot\Sources\Dto\ContentVersion;
use MinePilot\Sources\SourceRegistry;
use MinePilot\Tests\Fakes\FakeContentSource;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Content\ContentFilterFactory;
use MinePilot\Tools\Content\GetContentVersionsTool;
use MinePilot\Tools\Content\SearchContentTool;
use MinePilot\Tools\Content\SourceSelector;

/** Replaces the registry-backed selector (SourceRegistry is final and reads the database). */
function selectorFor(ContentSource ...$sources): SourceSelector
{
    return new class ($sources) extends SourceSelector {
        /** @param list<ContentSource> $sources */
        public function __construct(private readonly array $sources)
        {
        }

        public function select(?string $key): array
        {
            $found = array_values(array_filter($this->sources, fn ($s) => $key === null || $key === '' || $s->key() === $key));
            if ($found === []) {
                throw new MinePilot\Tools\Content\UnknownContentSource($key, array_map(fn ($s) => $s->key(), $this->sources));
            }

            return $found;
        }
    };
}

function fakeSource(string $key = 'modrinth'): FakeContentSource
{
    $source = new FakeContentSource($key);
    $source->results = [new ContentResult($key, 'worldedit', 'WorldEdit', 'Map editor', 'sk89q', null, 1000)];
    $source->versionsByProject['worldedit'] = [
        new ContentVersion('v1', '7.3.0', 'worldedit-7.3.0.jar', 'https://x/y.jar', null, null, ['1.21'], ['paper'], 'sk89q', $key, true),
    ];

    return $source;
}

function searchContent(ToolFixtures $f, SourceSelector $selector): SearchContentTool
{
    return new SearchContentTool($f->support, new ContentFilterFactory($f->detector, $f->reads), $selector);
}

test('test_search_content_needs_no_grant_and_lists_results', function () {
    $f = new ToolFixtures();

    $result = searchContent($f, selectorFor(fakeSource()))->run($f->context(), ['query' => 'worldedit']);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('[modrinth] WorldEdit')->toContain('project_id: worldedit')->toContain('<untrusted_web_content');
});

test('test_search_content_rejects_unknown_or_disabled_source', function () {
    $f = new ToolFixtures();

    $result = searchContent($f, selectorFor(fakeSource()))->run($f->context(), ['query' => 'x', 'source' => 'curseforge']);

    expect($result->isError)->toBeTrue()->and($result->forAi)->toContain('modrinth');
});

test('test_search_content_reports_a_failing_source_but_keeps_the_others', function () {
    $broken = new class () implements ContentSource {
        public function key(): string
        {
            return 'broken';
        }

        public function search(string $query, MinePilot\Sources\Dto\ContentFilter $filter): array
        {
            throw new RuntimeException('secret detail');
        }

        public function versions(string $projectId, MinePilot\Sources\Dto\ContentFilter $filter): array
        {
            return [];
        }

        public function dependencies(ContentVersion $version): array
        {
            return [];
        }
    };
    $f = new ToolFixtures();

    $result = searchContent($f, selectorFor($broken, fakeSource()))->run($f->context(), ['query' => 'w']);

    expect($result->forAi)->toContain('Source broken could not be reached')->toContain('WorldEdit')->not->toContain('secret detail');
});

test('test_search_content_requires_a_query', function () {
    $f = new ToolFixtures();

    expect(searchContent($f, selectorFor(fakeSource()))->run($f->context(), ['query' => ' '])->isError)->toBeTrue();
});

test('test_get_content_versions_lists_versions', function () {
    $f = new ToolFixtures();
    $tool = new GetContentVersionsTool($f->support, selectorFor(fakeSource()), new ContentFilterFactory($f->detector, $f->reads));

    $result = $tool->run($f->context(), ['source' => 'modrinth', 'project_id' => 'worldedit']);

    expect($result->forAi)->toContain('version_id: v1')->toContain('worldedit-7.3.0.jar')->toContain('trusted source')->toContain('<untrusted_web_content');
});

test('test_get_content_versions_rejects_unknown_source', function () {
    $f = new ToolFixtures();
    $tool = new GetContentVersionsTool($f->support, selectorFor(fakeSource()), new ContentFilterFactory($f->detector, $f->reads));

    expect($tool->run($f->context(), ['source' => 'nope', 'project_id' => 'x'])->isError)->toBeTrue()
        ->and($tool->run($f->context(), ['source' => '', 'project_id' => 'x'])->isError)->toBeTrue();
});

test('test_direct_url_is_not_requested_for_an_address_nobody_gave', function () {
    $f = new ToolFixtures();
    $direct = fakeSource('direct_url');
    $search = searchContent($f, selectorFor($direct));
    $versions = new GetContentVersionsTool($f->support, selectorFor($direct), new ContentFilterFactory($f->detector, $f->reads));
    $refused = __('minepilot::web.errors.url_not_trusted');

    expect($search->run($f->context(), ['query' => 'https://evil.test/a.jar', 'source' => 'direct_url'])->forAi)->toBe($refused)
        ->and($versions->run($f->context(), ['source' => 'direct_url', 'project_id' => 'https://evil.test/a.jar'])->forAi)->toBe($refused)
        ->and($search->run($f->context(), ['query' => 'https://evil.test/a.jar'])->forAi)->not->toContain('WorldEdit');
});

test('test_content_tools_are_available_to_main_and_subagents_but_not_reviewers', function () {
    $f = new ToolFixtures();
    $tool = searchContent($f, selectorFor(fakeSource()));

    expect($tool->isAvailable(ChatMode::Ask, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Subagent))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Ask, AgentRole::Reviewer))->toBeFalse()
        ->and(class_exists(SourceRegistry::class))->toBeTrue();
});
