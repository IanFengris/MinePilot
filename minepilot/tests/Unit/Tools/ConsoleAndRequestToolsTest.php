<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Support\Clock;
use MinePilot\Tools\Server\ReadConsoleTool;
use MinePilot\Tools\Server\RequestReadAccessTool;

function consoleTool(ToolFixtures $f): ReadConsoleTool
{
    return new ReadConsoleTool($f->support, $f->gateway, $f->reads);
}

function requestTool(ToolFixtures $f): RequestReadAccessTool
{
    return new RequestReadAccessTool($f->support, $f->reads, new Clock());
}

function logLines(int $count): string
{
    return implode("\n", array_map(static fn (int $i): string => 'line '.$i, range(1, $count)));
}

test('test_read_console_without_grant_is_refused', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/latest.log', logLines(5)));

    $result = consoleTool($f)->run($f->context(), []);

    expect($result->isError)->toBeTrue()->and($result->forAi)->toContain('request_read_access')->not->toContain('line 1');
});

test('test_read_console_returns_the_last_200_lines_by_default', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/latest.log', logLines(300)));

    $result = consoleTool($f)->run($f->context(['logs']), []);

    expect($result->isError)->toBeFalse()
        ->and($result->forAi)->toContain('line 300')->toContain('line 101')->not->toContain("line 100\n")
        ->and($result->forAi)->toContain('last 200 lines');
});

test('test_read_console_honours_the_lines_argument', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/latest.log', logLines(50)));

    $result = consoleTool($f)->run($f->context(['logs']), ['lines' => 3]);

    expect($result->forAi)->toContain("line 48\nline 49\nline 50")->not->toContain('line 47');
});

test('test_read_console_redacts_tokens_in_the_log', function () {
    $token = 'ghp_'.str_repeat('a', 36);
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/latest.log', "started\nusing $token now"));

    $result = consoleTool($f)->run($f->context(['logs']), []);

    expect($result->forAi)->not->toContain($token)->toContain('«redacted:github_token»');
});

test('test_read_console_falls_back_to_the_newest_file_in_logs', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/server.log', 'bedrock line'));

    $result = consoleTool($f)->run($f->context(['logs']), []);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('logs/server.log')->toContain('bedrock line');
});

test('test_read_console_reports_a_missing_log_folder_content', function () {
    $gateway = (new FakeServerGateway())->put('server.properties', 'a=b');
    $gateway->directories['logs'] = true;
    $f = new ToolFixtures($gateway);

    expect(consoleTool($f)->run($f->context(['logs']), [])->isError)->toBeTrue();
});

test('test_read_console_needs_the_console_read_permission', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/latest.log', 'x'), ['minepilot.console_read']);

    expect(consoleTool($f)->run($f->context(['logs']), [])->isError)->toBeTrue();
});

test('test_read_console_is_available_to_subagents', function () {
    $tool = consoleTool(new ToolFixtures());

    expect($tool->isAvailable(ChatMode::Ask, AgentRole::Subagent))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Reviewer))->toBeFalse();
});

test('test_request_read_access_returns_a_pending_read_request', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('plugins/a.jar', 'x'));

    $result = requestTool($f)->run($f->context(), ['paths' => ['/home/container/plugins', './server.properties'], 'reason' => 'Check plugins']);

    expect($result->isError)->toBeFalse()
        ->and($result->pending)->not->toBeNull()
        ->and($result->pending->type)->toBe(PendingType::ReadRequest)
        ->and($result->pending->payload)->toBe(['paths' => ['plugins', 'server.properties'], 'reason' => 'Check plugins', 'dropped' => []]);
});

test('test_request_read_access_drops_invalid_and_denied_paths', function () {
    $f = new ToolFixtures();

    $result = requestTool($f)->run($f->context(), ['paths' => ['../etc/passwd', '.pelican/x', 'plugins'], 'reason' => 'r']);

    expect($result->pending->payload['paths'])->toBe(['plugins'])
        ->and($result->forAi)->toContain('../etc/passwd')->toContain('.pelican/x');
});

test('test_request_read_access_with_only_bad_paths_makes_no_request', function () {
    $f = new ToolFixtures();

    $result = requestTool($f)->run($f->context(), ['paths' => ['../x', "a\0b"], 'reason' => 'r']);

    expect($result->isError)->toBeTrue()->and($result->pending)->toBeNull();
});

test('test_request_read_access_drops_every_path_when_user_may_not_read', function () {
    $f = new ToolFixtures(null, ['minepilot.file_read']);

    $result = requestTool($f)->run($f->context(), ['paths' => ['plugins'], 'reason' => 'r']);

    expect($result->isError)->toBeTrue()->and($result->pending)->toBeNull();
});

test('test_request_read_access_skips_paths_that_are_already_granted', function () {
    $f = new ToolFixtures();

    $result = requestTool($f)->run($f->context(['plugins']), ['paths' => ['plugins/a.jar'], 'reason' => 'r']);

    expect($result->isError)->toBeFalse()->and($result->pending)->toBeNull()->and($result->forAi)->toContain('already allowed');
});

test('test_request_read_access_redacts_and_limits_the_reason', function () {
    $f = new ToolFixtures();
    $reason = 'key sk-'.str_repeat('a', 30).str_repeat('b', 600);

    $result = requestTool($f)->run($f->context(), ['paths' => ['plugins'], 'reason' => $reason]);

    expect($result->pending->payload['reason'])->not->toContain('sk-aaaa')->and(mb_strlen($result->pending->payload['reason']))->toBeLessThanOrEqual(500);
});

test('test_request_read_access_is_for_the_main_agent_only', function () {
    $tool = requestTool(new ToolFixtures());

    expect($tool->isAvailable(ChatMode::Ask, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Ask, AgentRole::Subagent))->toBeFalse()
        ->and($tool->isAvailable(ChatMode::Ask, AgentRole::Reviewer))->toBeFalse();
});

test('test_request_read_access_requires_a_list_of_paths', function () {
    $f = new ToolFixtures();

    expect(requestTool($f)->run($f->context(), ['paths' => 'plugins', 'reason' => 'r'])->isError)->toBeTrue()
        ->and(requestTool($f)->run($f->context(), ['paths' => [], 'reason' => 'r'])->isError)->toBeTrue();
});

test('test_read_console_reads_with_the_log_cap_and_returns_valid_utf8', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/latest.log', "✅ done\ncaf\xE9"));

    $result = consoleTool($f)->run($f->context(['logs']), []);

    expect($result->forAi)->toContain('✅ done')
        ->and(mb_check_encoding($result->forAi, 'UTF-8'))->toBeTrue()
        ->and($f->gateway->readLimits['logs/latest.log'])->toBe((int) config('minepilot.console_log_max_bytes'));
});

test('test_read_console_keeps_the_newest_lines_when_the_output_is_too_long', function () {
    config(['minepilot.tool_output_max_chars' => 300]);
    $f = new ToolFixtures((new FakeServerGateway())->put('logs/latest.log', logLines(100)));

    $text = consoleTool($f)->run($f->context(['logs']), [])->forAi;

    expect($text)->toEndWith("line 99\nline 100")->not->toContain("line 1\n")->toStartWith('Log: logs/latest.log')
        ->and(mb_strlen($text))->toBeLessThanOrEqual(300);
});
