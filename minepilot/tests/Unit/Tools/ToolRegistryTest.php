<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Container\Container;
use MinePilot\Enums\AgentRole;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Enums\ChatMode;
use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Support\Clock;
use MinePilot\Tools\Server\GetServerSummaryTool;
use MinePilot\Tools\Server\InstalledContentFormatter;
use MinePilot\Tools\Server\ListDirectoryTool;
use MinePilot\Tools\Server\ListInstalledContentTool;
use MinePilot\Tools\Server\ReadConsoleTool;
use MinePilot\Tools\Server\ReadFileTool;
use MinePilot\Tools\Server\RequestReadAccessTool;
use MinePilot\Tools\Server\SearchFilesTool;
use MinePilot\Tools\Server\ServerSummaryFormatter;
use MinePilot\Tools\ToolRegistry;

function summaryTool(ToolFixtures $f): GetServerSummaryTool
{
    return new GetServerSummaryTool(
        $f->support,
        $f->gateway,
        $f->detector,
        $f->scanner,
        $f->reads,
        new ServerSummaryFormatter(),
        new InstalledContentFormatter(),
    );
}

function contentGateway(): FakeServerGateway
{
    return (new FakeServerGateway())->put('plugins/WorldEdit-bukkit-7.3.0.jar', 'x')->put('server.properties', 'a=b');
}

function registryFor(ToolFixtures $f): ToolRegistry
{
    $tools = [
        new GetServerSummaryTool($f->support, $f->gateway, $f->detector, $f->scanner, $f->reads, new ServerSummaryFormatter(), new InstalledContentFormatter()),
        new RequestReadAccessTool($f->support, $f->reads, new Clock()),
        new ReadFileTool($f->support, $f->gateway, $f->reads, $f->redactor),
        new ListDirectoryTool($f->support, $f->gateway, $f->reads),
        new SearchFilesTool($f->support, $f->gateway, $f->reads),
        new ReadConsoleTool($f->support, $f->gateway, $f->reads),
        new ListInstalledContentTool($f->support, $f->scanner, $f->reads, new InstalledContentFormatter()),
    ];
    $container = new Container();
    foreach ($tools as $tool) {
        $container->instance($tool::class, $tool);
    }

    return new ToolRegistry($container, array_map(static fn ($t): string => $t::class, $tools));
}

test('test_summary_needs_no_grant_and_lists_facts_and_content', function () {
    $f = new ToolFixtures(contentGateway());

    $result = summaryTool($f)->run($f->context(), []);

    expect($result->isError)->toBeFalse()
        ->and($result->forAi)->toContain('Survival')->toContain('Paper')->toContain('Java')
        ->toContain('memory 4096 MB')->toContain('disk unlimited')->toContain('Status: running')
        ->toContain('WorldEdit-bukkit 7.3.0');
});

test('test_summary_leaves_out_installed_content_without_file_read', function () {
    $f = new ToolFixtures(contentGateway(), ['file.read']);

    $result = summaryTool($f)->run($f->context(), []);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('Survival')->not->toContain('WorldEdit');
});

test('test_summary_survives_unreachable_resources', function () {
    $f = new ToolFixtures(contentGateway());
    $broken = Mockery::mock(ServerGateway::class);
    $broken->shouldReceive('resources')->andThrow(new GatewayFailure('unreachable'));
    $tool = new GetServerSummaryTool(
        $f->support,
        $broken,
        $f->detector,
        $f->scanner,
        $f->reads,
        new ServerSummaryFormatter(),
        new InstalledContentFormatter(),
    );

    expect($tool->run($f->context(), [])->forAi)->toContain('unavailable');
});

test('test_list_installed_content_lists_names_without_a_grant', function () {
    $f = new ToolFixtures(contentGateway());
    $tool = new ListInstalledContentTool($f->support, $f->scanner, $f->reads, new InstalledContentFormatter());

    $result = $tool->run($f->context(), []);

    expect($result->forAi)->toContain('WorldEdit-bukkit 7.3.0')->toContain('plugins/WorldEdit-bukkit-7.3.0.jar');
});

test('test_list_installed_content_is_refused_without_file_read', function () {
    $f = new ToolFixtures(contentGateway(), ['minepilot.file_read']);
    $tool = new ListInstalledContentTool($f->support, $f->scanner, $f->reads, new InstalledContentFormatter());

    $result = $tool->run($f->context(), []);

    expect($result->isError)->toBeTrue()->and($result->forAi)->not->toContain('WorldEdit');
});

test('test_registry_gives_main_agent_all_server_tools_in_both_modes', function () {
    $registry = registryFor(new ToolFixtures());

    foreach ([ChatMode::Ask, ChatMode::Agent] as $mode) {
        $names = array_map(static fn ($d): string => $d->name, $registry->definitionsFor($mode, AgentRole::Main));
        expect($names)->toBe([
            'get_server_summary', 'request_read_access', 'read_file', 'list_directory',
            'search_files', 'read_console', 'list_installed_content',
        ]);
    }
});

test('test_registry_hides_request_read_access_from_subagents_and_everything_from_reviewers', function () {
    $registry = registryFor(new ToolFixtures());

    $names = array_map(static fn ($d): string => $d->name, $registry->definitionsFor(ChatMode::Ask, AgentRole::Subagent));

    expect($names)->not->toContain('request_read_access')->toContain('read_file')
        ->and($registry->definitionsFor(ChatMode::Agent, AgentRole::Reviewer))->toBe([]);
});

test('test_registry_find_and_definitions_are_well_formed', function () {
    $registry = registryFor(new ToolFixtures());

    expect($registry->find('read_file'))->toBeInstanceOf(ReadFileTool::class)
        ->and($registry->find('nope'))->toBeNull()
        ->and($registry->all())->toHaveCount(7);

    foreach ($registry->definitionsFor(ChatMode::Ask, AgentRole::Main) as $definition) {
        expect($definition->description)->not->toBe('')->not->toContain('minepilot::')
            ->and($definition->jsonSchema['type'])->toBe('object')
            ->and(json_encode($definition->jsonSchema))->not->toBeFalse();
    }
});

test('test_every_tool_name_matches_its_constant_and_is_snake_case', function () {
    foreach (registryFor(new ToolFixtures())->all() as $tool) {
        expect($tool->name())->toBe($tool::NAME)->toMatch('/^[a-z]+(_[a-z]+)*$/');
    }
});
