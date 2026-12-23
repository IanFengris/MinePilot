<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\RunStatus;
use MinePilot\Plans\ConversationRef;
use MinePilot\Tests\Feature\Chat\ChatFixture as F;

/** Ask mode, the AI offers a switch and the conversation waits. */
function chatOfferedSwitch(F $f): MinePilot\Conversation\ConversationState
{
    $f->adapter->queueToolCall('request_mode_switch', ['to' => 'agent', 'reason' => 'Edit server.properties'], id: 'call_m');
    $f->chat()->sendMessage($f->user, $f->server, 'Set view-distance to 10');

    return $f->state();
}

test('test_the_ai_cannot_switch_the_mode_itself_it_only_offers', function () {
    $f = F::make();

    $state = chatOfferedSwitch($f);

    expect($state->mode)->toBe(ChatMode::Ask)
        ->and($state->runStatus)->toBe(RunStatus::WaitingForUser)
        ->and($state->pending?->type)->toBe(PendingType::ModeSwitch)
        ->and($state->pending?->payload['reason'])->toBe('Edit server.properties');
});

test('test_accepting_the_switch_changes_the_mode_and_resumes', function () {
    $f = F::make();
    $waiting = chatOfferedSwitch($f);
    $f->adapter->queueText('Switched. Preparing a plan.');

    $f->chat()->answerModeSwitch($f->user, $f->server, ConversationRef::of($waiting), $waiting->pending->id, true);

    $state = $f->state();
    expect($state->mode)->toBe(ChatMode::Agent)
        ->and($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->messages[2]->toolCallId)->toBe('call_m')
        ->and($state->messages[2]->text)->toBe('The user switched to Agent mode.')
        ->and($f->toolNames(1))->toContain('propose_plan');
});

test('test_declining_the_switch_keeps_ask_mode_and_resumes', function () {
    $f = F::make();
    $waiting = chatOfferedSwitch($f);
    $f->adapter->queueText('Fine, here is how to do it by hand.');

    $f->chat()->answerModeSwitch($f->user, $f->server, ConversationRef::of($waiting), $waiting->pending->id, false);

    $state = $f->state();
    expect($state->mode)->toBe(ChatMode::Ask)
        ->and($state->messages[2]->text)->toBe('The user stayed in Ask mode.')
        ->and($state->runStatus)->toBe(RunStatus::Idle);
});

test('test_a_card_from_an_older_conversation_cannot_switch_the_new_one', function () {
    $f = F::make();
    $waiting = chatOfferedSwitch($f);
    $oldRef = ConversationRef::of($waiting);
    $oldId = $waiting->pending->id;
    $f->chat()->newConversation($f->user, $f->server);

    expect(fn () => $f->chat()->answerModeSwitch($f->user, $f->server, $oldRef, $oldId, true))
        ->toThrow(MinePilot\Exceptions\StalePendingAnswer::class);
    expect($f->state()->mode)->toBe(ChatMode::Ask);
});

test('test_the_toggle_to_agent_answers_an_open_switch_offer', function () {
    $f = F::make();
    chatOfferedSwitch($f);
    $f->adapter->queueText('Ready.');

    $f->chat()->setMode($f->user, $f->server, ChatMode::Agent);

    $state = $f->state();
    expect($state->mode)->toBe(ChatMode::Agent)->and($state->pending)->toBeNull()->and($state->runStatus)->toBe(RunStatus::Idle);
});
