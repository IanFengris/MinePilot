<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use MinePilot\Ai\Dto\Citation;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Conversation\ReadGrant;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\ProviderType;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\RunStatus;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanStep;

function fullState(): ConversationState
{
    $now = CarbonImmutable::parse('2026-03-04T05:06:07Z');
    $state = ConversationState::create(7, 9, $now);
    $state->mode = ChatMode::Agent;
    $state->modelSelection = 'gpt-test';
    $state->provider = ProviderType::Anthropic;
    $state->runStatus = RunStatus::WaitingForUser;
    $state->cancelRequested = true;
    $state->summary = 'Earlier summary';
    $state->summarizedUntil = 3;
    $state->exclusions = ['do not restart'];
    $state->stepCounter = 4;
    $state->version = 12;
    $state->messages = [
        new StoredMessage('m1', MessageRole::Assistant, 'hi', $now, [new ToolCall('c1', 'read_file', ['path' => '/a'])], null, 'main', new Usage(1, 2), ['att1'], [new Citation('T', 'https://example.com')]),
        new StoredMessage('m2', MessageRole::Tool, 'result', $now, [], 'c1'),
    ];
    $state->readGrants = [new ReadGrant(['/plugins'], $now)];
    $step = (new PlanStep(0, StepType::FileWrite, ['path' => '/a', 'content' => 'x'], 'because', RiskLevel::Medium))
        ->withPreview(new StepPreview('Edit a', '--- diff', 'abc'));
    $state->plans = ['p1' => new Plan('p1', 'Title', [$step], ['no restart'], PlanStatus::AwaitingApproval, 'hash1', ['note'], 7, $now, 'exec-1')];
    $state->pending = new PendingInteraction('pi1', PendingType::Plan, ['plan_id' => 'p1'], $now, 'c2');
    $state->activity = [new ActivityEvent('e1', 'main', null, ActivityType::AiCall, 'Call', ActivityStatus::Completed, $now, $now->addSecond(), 'in', 'out', new Usage(3, 4), [new Citation('C', 'https://c.test')])];
    $state->usageByAgent = ['main' => new Usage(5, 6)];
    $state->subagents = ['sub-1' => [new StoredMessage('s1', MessageRole::User, 'task', $now, [], null, 'sub-1')]];

    return $state;
}

test('test_conversation_state_round_trips_through_arrays', function () {
    $state = fullState();

    $copy = ConversationState::fromArray($state->toArray());

    expect($copy->toArray())->toEqual($state->toArray())
        ->and($copy->runId)->toBe($state->runId)
        ->and($copy->cancelRequested)->toBeTrue()
        ->and($copy->plans['p1']->executionId)->toBe('exec-1')
        ->and($copy->plans['p1']->steps[0]->baseSha256)->toBe('abc')
        ->and($copy->messages[0]->toolCalls[0]->name)->toBe('read_file');
});

test('test_state_survives_json_encoding', function () {
    $state = fullState();

    $copy = ConversationState::fromArray(json_decode(json_encode($state->toArray(), JSON_THROW_ON_ERROR), true));

    expect($copy->toArray())->toEqual($state->toArray());
});

test('test_new_state_starts_in_ask_mode_and_idle_with_a_run_id', function () {
    $state = ConversationState::create(1, 2, CarbonImmutable::now());

    expect($state->mode)->toBe(ChatMode::Ask)
        ->and($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->runId)->not->toBe('')
        ->and($state->cancelRequested)->toBeFalse();
});

test('test_has_read_grant_uses_grants', function () {
    $state = fullState();

    expect($state->hasReadGrant('/plugins/x/y.yml'))->toBeTrue()
        ->and($state->hasReadGrant('/world/level.dat'))->toBeFalse();
});

test('test_open_plan_returns_only_awaiting_plan', function () {
    $state = fullState();
    expect($state->openPlan()?->id)->toBe('p1');

    $state->plans['p1'] = $state->plans['p1']->withStatus(PlanStatus::Superseded);
    expect($state->openPlan())->toBeNull();
});

test('test_add_usage_accumulates_per_agent', function () {
    $state = ConversationState::create(1, 2, CarbonImmutable::now());
    $state->addUsage('main', new Usage(1, 2));
    $state->addUsage('main', new Usage(3, 4));

    expect($state->usageByAgent['main']->inputTokens)->toBe(4)
        ->and($state->usageByAgent['main']->outputTokens)->toBe(6);
});
