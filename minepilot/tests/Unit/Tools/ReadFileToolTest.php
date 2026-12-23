<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Server\ReadFileTool;

function readFileTool(ToolFixtures $f): ReadFileTool
{
    return new ReadFileTool($f->support, $f->gateway, $f->reads, $f->redactor);
}

function propertiesGateway(): FakeServerGateway
{
    return (new FakeServerGateway())->put('server.properties', "motd=Hi\nrcon.password=hunter2\nmax-players=20\n");
}

test('test_read_file_without_grant_tells_ai_to_request_access', function () {
    $f = new ToolFixtures(propertiesGateway());

    $result = readFileTool($f)->run($f->context(), ['path' => 'server.properties']);

    expect($result->isError)->toBeTrue()
        ->and($result->forAi)->toContain('request_read_access')->toContain('server.properties')
        ->and($result->forAi)->not->toContain('motd');
});

test('test_read_file_with_grant_returns_the_file', function () {
    $f = new ToolFixtures(propertiesGateway());

    $result = readFileTool($f)->run($f->context(['server.properties']), ['path' => '/home/container/server.properties']);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('motd=Hi')->toContain('max-players=20');
});

test('test_read_file_grant_on_folder_covers_files_inside', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('plugins/EssentialsX/config.yml', 'a: 1'));

    $result = readFileTool($f)->run($f->context(['plugins']), ['path' => 'plugins/EssentialsX/config.yml']);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('a: 1');
});

test('test_read_file_redacts_secrets_in_config_files', function () {
    $f = new ToolFixtures(propertiesGateway());

    $result = readFileTool($f)->run($f->context(['server.properties']), ['path' => 'server.properties']);

    expect($result->forAi)->not->toContain('hunter2')->toContain('«redacted:rcon.password»')->toContain('motd=Hi');
});

test('test_read_file_redacts_a_secret_even_when_the_line_range_excludes_nothing_around_it', function () {
    $f = new ToolFixtures(propertiesGateway());

    $result = readFileTool($f)->run($f->context(['server.properties']), ['path' => 'server.properties', 'start_line' => 2, 'end_line' => 2]);

    expect($result->forAi)->toContain('lines 2-2 of')->toContain('«redacted:rcon.password»')
        ->not->toContain('motd')->not->toContain('hunter2');
});

test('test_read_file_hides_the_whole_velocity_forwarding_secret', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('forwarding.secret', 'abcSECRETvalue'));

    $result = readFileTool($f)->run($f->context(['']), ['path' => 'forwarding.secret']);

    expect($result->forAi)->not->toContain('abcSECRETvalue')->toContain('«redacted:forwarding.secret»');
});

test('test_read_file_returns_a_line_range', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('a.txt', "one\ntwo\nthree\nfour"));

    $result = readFileTool($f)->run($f->context(['a.txt']), ['path' => 'a.txt', 'start_line' => 2, 'end_line' => 3]);

    expect($result->forAi)->toContain("two\nthree")->not->toContain('one')->not->toContain('four')->toContain('lines 2-3 of 4');
});

test('test_read_file_rejects_a_reversed_line_range', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('a.txt', "one\ntwo"));

    $result = readFileTool($f)->run($f->context(['a.txt']), ['path' => 'a.txt', 'start_line' => 3, 'end_line' => 2]);

    expect($result->isError)->toBeTrue();
});

test('test_read_file_truncates_long_output_with_a_note', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('big.log', str_repeat('x', 25000)));

    $result = readFileTool($f)->run($f->context(['big.log']), ['path' => 'big.log']);

    expect($result->forAi)->toContain('truncated at 20000 characters')
        ->and(mb_strlen($result->forAi))->toBeLessThan(20300);
});

test('test_read_file_rejects_bad_paths', function (string $path) {
    $f = new ToolFixtures(propertiesGateway());

    $result = readFileTool($f)->run($f->context(['']), ['path' => $path]);

    expect($result->isError)->toBeTrue()->and($result->forAi)->not->toContain('motd');
})->with(['../etc/passwd', 'plugins/../../x', '/etc/passwd', "a\0b", 'a\\b', '.pelican/token', '.WINGS/x']);

test('test_read_file_requires_the_path_argument', function () {
    $f = new ToolFixtures();

    expect(readFileTool($f)->run($f->context(['']), [])->isError)->toBeTrue();
});

test('test_read_file_refuses_when_user_may_not_read_files', function () {
    $f = new ToolFixtures(propertiesGateway(), ['file.read']);

    $result = readFileTool($f)->run($f->context(['server.properties']), ['path' => 'server.properties']);

    expect($result->isError)->toBeTrue()->and($result->forAi)->not->toContain('motd');
});

test('test_read_file_refuses_when_minepilot_file_read_is_missing', function () {
    $f = new ToolFixtures(propertiesGateway(), ['minepilot.file_read']);

    $result = readFileTool($f)->run($f->context(['server.properties']), ['path' => 'server.properties']);

    expect($result->isError)->toBeTrue()->and($result->forAi)->not->toContain('motd');
});

test('test_read_file_is_available_to_main_and_subagents_in_both_modes_but_not_reviewers', function () {
    $tool = readFileTool(new ToolFixtures());

    expect($tool->isAvailable(ChatMode::Ask, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Ask, AgentRole::Subagent))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Reviewer))->toBeFalse();
});

test('test_read_file_records_an_activity_event', function () {
    $f = new ToolFixtures(propertiesGateway());
    $tool = readFileTool($f);

    $tool->run($f->context(['server.properties']), ['path' => 'server.properties']);
    $tool->run($f->context(), ['path' => 'server.properties']);

    expect($f->sink->events)->toHaveCount(2)
        ->and($f->sink->events[0]->type)->toBe(ActivityType::ToolCall)
        ->and($f->sink->events[0]->status)->toBe(ActivityStatus::Completed)
        ->and($f->sink->events[0]->title)->toContain('read_file')
        ->and($f->sink->events[0]->output)->not->toContain('hunter2')
        ->and($f->sink->events[1]->status)->toBe(ActivityStatus::Failed);
});

test('test_read_file_never_writes_to_the_server', function () {
    $f = new ToolFixtures(propertiesGateway());

    readFileTool($f)->run($f->context(['server.properties']), ['path' => 'server.properties']);

    expect($f->gateway->writeLog)->toBe([]);
});

test('test_read_file_keeps_multibyte_characters_and_scrubs_invalid_utf8', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('a.txt', "✅ Å\r\ncaf\xE9"));

    $result = readFileTool($f)->run($f->context(['a.txt']), ['path' => 'a.txt']);

    expect($result->forAi)->toContain('✅ Å')->toContain('lines 1-2 of 2')
        ->and(mb_check_encoding($result->forAi, 'UTF-8'))->toBeTrue();
});
