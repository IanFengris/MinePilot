<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Security\RedactionRules;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Flow\RequestModeSwitchTool;

function modeSwitchTool(): RequestModeSwitchTool
{
    return new RequestModeSwitchTool(new SecretRedactor(new RedactionRules()), new Clock());
}

test('test_the_switch_offer_exists_only_in_ask_mode_for_the_main_agent', function () {
    $tool = modeSwitchTool();

    expect($tool->isAvailable(ChatMode::Ask, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Main))->toBeFalse()
        ->and($tool->isAvailable(ChatMode::Ask, AgentRole::Subagent))->toBeFalse()
        ->and($tool->isAvailable(ChatMode::Ask, AgentRole::Reviewer))->toBeFalse();
});

test('test_run_returns_a_pending_request_and_never_changes_the_mode', function () {
    $context = (new ToolFixtures())->context(mode: ChatMode::Ask);

    $result = modeSwitchTool()->run($context, ['to' => 'agent', 'reason' => 'Edit server.properties']);

    expect($result->isError)->toBeFalse()
        ->and($result->pending?->type)->toBe(PendingType::ModeSwitch)
        ->and($result->pending?->payload)->toBe(['to' => 'agent', 'reason' => 'Edit server.properties'])
        ->and($context->state->mode)->toBe(ChatMode::Ask);
});

test('test_only_a_switch_to_agent_can_be_requested', function () {
    $context = (new ToolFixtures())->context(mode: ChatMode::Ask);

    $result = modeSwitchTool()->run($context, ['to' => 'ask', 'reason' => 'x']);

    expect($result->isError)->toBeTrue()->and($result->pending)->toBeNull();
});

test('test_the_reason_is_redacted_and_cut_before_the_user_sees_it', function () {
    $context = (new ToolFixtures())->context(mode: ChatMode::Ask);
    $secret = 'sk-'.str_repeat('a', 30);

    $secretResult = modeSwitchTool()->run($context, ['to' => 'agent', 'reason' => "use key $secret"]);
    $longResult = modeSwitchTool()->run($context, ['to' => 'agent', 'reason' => str_repeat('b', 5000)]);

    expect($secretResult->pending?->payload['reason'])->not->toContain($secret)->toContain('«redacted:')
        ->and(mb_strlen($longResult->pending?->payload['reason']))->toBe((int) config('minepilot.tool_reason_max_chars'));
});

test('test_the_schema_allows_only_agent_as_target', function () {
    $schema = modeSwitchTool()->jsonSchema();

    expect($schema['properties']['to']['enum'])->toBe(['agent'])->and($schema['required'])->toBe(['to', 'reason']);
});
