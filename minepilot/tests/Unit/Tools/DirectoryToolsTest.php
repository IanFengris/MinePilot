<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Server\ListDirectoryTool;
use MinePilot\Tools\Server\SearchFilesTool;

function listTool(ToolFixtures $f): ListDirectoryTool
{
    return new ListDirectoryTool($f->support, $f->gateway, $f->reads);
}

function searchTool(ToolFixtures $f): SearchFilesTool
{
    return new SearchFilesTool($f->support, $f->gateway, $f->reads);
}

function pluginsGateway(): FakeServerGateway
{
    $gateway = (new FakeServerGateway())
        ->put('plugins/WorldEdit.jar', 'x')
        ->put('plugins/EssentialsX/config.yml', 'a: 1')
        ->put('server.properties', 'a=b');
    // put() refuses denied paths like the real gateway; listings can still show them, so set it directly.
    $gateway->files['.pelican/secret.txt'] = 'x';

    return $gateway;
}

test('test_list_directory_without_grant_is_refused', function () {
    $f = new ToolFixtures(pluginsGateway());

    $result = listTool($f)->run($f->context(), ['path' => 'plugins']);

    expect($result->isError)->toBeTrue()->and($result->forAi)->toContain('request_read_access')->not->toContain('WorldEdit');
});

test('test_list_directory_with_grant_lists_entries', function () {
    $f = new ToolFixtures(pluginsGateway());

    $result = listTool($f)->run($f->context(['plugins']), ['path' => 'plugins']);

    expect($result->isError)->toBeFalse()
        ->and($result->forAi)->toContain('[file] WorldEdit.jar (1 bytes)')->toContain('[dir]  EssentialsX/');
});

test('test_list_directory_hides_denied_entries_in_the_root', function () {
    $f = new ToolFixtures(pluginsGateway());

    $result = listTool($f)->run($f->context(['']), ['path' => '']);

    expect($result->forAi)->toContain('server.properties')->not->toContain('.pelican');
});

test('test_list_directory_rejects_traversal_and_denied_paths', function (string $path) {
    $f = new ToolFixtures(pluginsGateway());

    expect(listTool($f)->run($f->context(['']), ['path' => $path])->isError)->toBeTrue();
})->with(['..', 'plugins/../..', '.pelican', '/etc']);

test('test_list_directory_refuses_without_native_read_permission', function () {
    $f = new ToolFixtures(pluginsGateway(), ['file.read-content']);

    expect(listTool($f)->run($f->context(['plugins']), ['path' => 'plugins'])->isError)->toBeTrue();
});

test('test_search_files_without_grant_is_refused', function () {
    $f = new ToolFixtures(pluginsGateway());

    $result = searchTool($f)->run($f->context(), ['path' => 'plugins', 'name_contains' => 'edit']);

    expect($result->isError)->toBeTrue()->and($result->forAi)->not->toContain('WorldEdit');
});

test('test_search_files_finds_matches_case_insensitively_below_the_folder', function () {
    $f = new ToolFixtures(pluginsGateway());

    $result = searchTool($f)->run($f->context(['plugins']), ['path' => 'plugins', 'name_contains' => 'CONFIG']);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('plugins/EssentialsX/config.yml');
});

test('test_search_files_never_returns_denied_names', function () {
    $f = new ToolFixtures(pluginsGateway());

    $result = searchTool($f)->run($f->context(['']), ['path' => '', 'name_contains' => 'secret']);

    expect($result->forAi)->not->toContain('.pelican');
});

test('test_search_files_stops_at_the_depth_limit', function () {
    $gateway = (new FakeServerGateway())
        ->put('a/b/c/near-target.txt', 'x')
        ->put('a/b/c/d/far-target.txt', 'x');
    $f = new ToolFixtures($gateway);

    $result = searchTool($f)->run($f->context(['']), ['path' => '', 'name_contains' => 'target']);

    // Entries up to 4 levels below the start are searched: a/b/c/near-target.txt is level 4, far-target.txt is level 5.
    expect($result->forAi)->toContain('a/b/c/near-target.txt')->not->toContain('far-target');
});

test('test_search_files_caps_the_number_of_results', function () {
    $gateway = new FakeServerGateway();
    for ($i = 0; $i < 250; $i++) {
        $gateway->put(sprintf('logs/match-%03d.log', $i), 'x');
    }
    $f = new ToolFixtures($gateway);

    $result = searchTool($f)->run($f->context(['logs']), ['path' => 'logs', 'name_contains' => 'match']);

    expect(substr_count($result->forAi, 'logs/match-'))->toBe(200)->and($result->forAi)->toContain('Stopped at 200 results');
});

test('test_search_files_reports_when_nothing_matches', function () {
    $f = new ToolFixtures(pluginsGateway());

    $result = searchTool($f)->run($f->context(['plugins']), ['path' => 'plugins', 'name_contains' => 'zzz']);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('No file or folder name');
});

test('test_search_files_rejects_an_empty_needle', function () {
    $f = new ToolFixtures(pluginsGateway());

    expect(searchTool($f)->run($f->context(['plugins']), ['path' => 'plugins', 'name_contains' => '  '])->isError)->toBeTrue();
});
