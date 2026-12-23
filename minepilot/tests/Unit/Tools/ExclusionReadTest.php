<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Server\GetServerSummaryTool;
use MinePilot\Tools\Server\ListDirectoryTool;
use MinePilot\Tools\Server\ListInstalledContentTool;
use MinePilot\Tools\Server\ReadConsoleTool;
use MinePilot\Tools\Server\ReadFileTool;
use MinePilot\Tools\Server\SearchFilesTool;
use MinePilot\Tools\Server\ServerSummaryFormatter;

function exclusionReadTool(ToolFixtures $f): ReadFileTool
{
    return new ReadFileTool($f->support, $f->gateway, $f->reads, $f->redactor);
}

test('test_an_excluded_path_is_refused_even_with_a_read_grant', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('plugins/EssentialsX/config.yml', 'secret-ish: 1')->put('plugins/Other/a.yml', 'ok: 1'));
    $context = $f->context(['plugins']);
    $context->state->exclusions = ['plugins/EssentialsX'];

    $blocked = exclusionReadTool($f)->run($context, ['path' => 'plugins/EssentialsX/config.yml']);
    $allowed = exclusionReadTool($f)->run($context, ['path' => 'plugins/Other/a.yml']);

    expect($blocked->isError)->toBeTrue()
        ->and($blocked->forAi)->toContain('excluded')->not->toContain('secret-ish')
        ->and($allowed->isError)->toBeFalse()->and($allowed->forAi)->toContain('ok: 1');
});

test('test_an_excluded_path_cannot_be_requested_for_reading', function () {
    $f = new ToolFixtures();
    $context = $f->context();
    $context->state->exclusions = ['world*'];

    expect($f->reads->readablePath($context, 'world_nether/level.dat'))->toBeNull()
        ->and($f->reads->readablePath($context, 'plugins/a.yml'))->toBe('plugins/a.yml');
});

test('test_excluded_files_are_hidden_from_console_listing_and_search', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/private.log', 'PRIVATE')->put('plugins/Hidden/a.yml', 'x')->put('plugins/Open/a.yml', 'x'));
    $context = $f->context(['logs', 'plugins']);
    $context->state->exclusions = ['logs/private.log', 'plugins/Hidden'];

    $console = (new ReadConsoleTool($f->support, $f->gateway, $f->reads))->run($context, []);
    $list = (new ListDirectoryTool($f->support, $f->gateway, $f->reads))->run($context, ['path' => 'plugins']);
    $search = (new SearchFilesTool($f->support, $f->gateway, $f->reads))->run($context, ['path' => 'plugins', 'name_contains' => 'a.yml']);

    expect($console->isError)->toBeTrue()->and($console->forAi)->not->toContain('PRIVATE')
        ->and($list->forAi)->toContain('Open')->not->toContain('Hidden')
        ->and($search->forAi)->toContain('plugins/Open/a.yml')->not->toContain('Hidden');
});

test('test_excluded_plugins_are_hidden_from_the_installed_list_and_the_summary', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('plugins/Hidden-1.0.jar', 'x')->put('plugins/Open-1.0.jar', 'x'));
    $context = $f->context(['plugins']);
    $context->state->exclusions = ['plugins/Hidden-1.0.jar'];

    $list = (new ListInstalledContentTool($f->support, $f->scanner, $f->reads, $f->content()))->run($context, []);
    $summary = (new GetServerSummaryTool($f->support, $f->gateway, $f->detector, $f->scanner, $f->reads, new ServerSummaryFormatter(), $f->content()))->run($context, []);

    expect($list->forAi)->toContain('Open')->not->toContain('Hidden')
        ->and($summary->forAi)->toContain('Open')->not->toContain('Hidden');
});
