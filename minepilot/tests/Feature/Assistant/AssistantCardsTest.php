<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Bus;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\ExecutePlanJob;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanService;
use MinePilot\Tests\Feature\Assistant\AssistantFixture as A;
use MinePilot\Tests\Feature\Chat\ChatFixture;
use MinePilot\Tests\Feature\Plans\PlansFixture;
use MinePilot\Tools\Flow\ProposePlanTool;

/** Agent mode with one open plan and its pending card. */
function assistantOpenPlan(ChatFixture $f): Plan
{
    $f->base->gateway->put('plugins/x/config.yml', "a: 1\n");
    $f->chat()->setMode($f->user, $f->server, ChatMode::Agent);
    $plan = app(PlanService::class)->createFromProposal(
        $f->user,
        $f->server,
        PlansFixture::proposal([PlansFixture::step('file_write', ['path' => 'plugins/x/config.yml', 'content' => "a: 2\n"])]),
        ConversationRef::of($f->state()),
    );
    A::pending($f, PendingType::Plan, [ProposePlanTool::PAYLOAD_PLAN_ID => $plan->id, ProposePlanTool::PAYLOAD_HASH => $plan->hash]);

    return $plan;
}

test('test_read_request_card_shows_paths_and_reason', function () {
    $f = A::make();
    A::pending($f, PendingType::ReadRequest, ['paths' => ['logs/latest.log'], 'reason' => 'Find the crash']);

    A::page($f)
        ->assertSee('logs/latest.log')
        ->assertSee('Find the crash')
        ->assertSee(__('minepilot::chat.buttons.allow'))
        ->assertSee(__('minepilot::chat.buttons.deny'));
});

test('test_allow_adds_a_read_grant_through_the_chat_service', function () {
    $f = A::make();
    $f->base->gateway->put('logs/latest.log', 'x');
    $state = A::pending($f, PendingType::ReadRequest, ['paths' => ['logs/latest.log'], 'reason' => 'r']);
    $f->adapter->queueText('Thanks');

    A::page($f)->call('answerRead', 'pending-1', true, $state->id, $state->runId);

    expect($f->state()->hasReadGrant('logs/latest.log'))->toBeTrue()
        ->and($f->state()->pending)->toBeNull();
});

test('test_a_stale_card_only_notifies_and_changes_nothing', function () {
    $f = A::make();
    $state = A::pending($f, PendingType::ReadRequest, ['paths' => ['a.txt'], 'reason' => 'r']);

    A::page($f)->call('answerRead', 'pending-1', true, $state->id, 'old-run');

    Notification::assertNotified(__('minepilot::chat.errors.stale_answer'));
    expect($f->state()->readGrants)->toBe([]);
});

test('test_mode_switch_card_accept_switches_to_agent', function () {
    $f = A::make();
    $state = A::pending($f, PendingType::ModeSwitch, ['to' => 'agent', 'reason' => 'Edit a file']);
    $f->adapter->queueText('Ok');

    A::page($f)
        ->assertSee('Edit a file')
        ->assertSee(__('minepilot::assistant.mode_switch.stay'))
        ->call('answerModeSwitch', 'pending-1', true, $state->id, $state->runId);

    expect($f->state()->mode)->toBe(ChatMode::Agent);
});

test('test_plan_card_shows_steps_and_approve_queues_the_execution', function () {
    $f = A::make();
    $plan = assistantOpenPlan($f);
    $state = $f->state();
    Bus::fake();

    A::page($f)
        ->assertSee($plan->title)
        ->assertSee(__('minepilot::enums.step_type.file_write'))
        ->assertSee(__('minepilot::chat.buttons.approve'))
        ->call('approvePlan', $plan->id, $plan->hash, $state->id, $state->runId);

    Bus::assertDispatched(ExecutePlanJob::class);
});

test('test_reject_closes_the_plan_card', function () {
    $f = A::make();
    $plan = assistantOpenPlan($f);
    $state = $f->state();
    $f->adapter->queueText('What should change?');

    A::page($f)->call('rejectPlan', $plan->id, $state->id, $state->runId);

    expect($f->state()->pending)->toBeNull();
});

test('test_the_page_polls_only_while_a_run_is_active', function () {
    $f = A::make();
    A::page($f)->assertDontSeeHtml('wire:poll');

    foreach ([RunStatus::Running, RunStatus::Executing, RunStatus::Cancelling] as $status) {
        $f->store()->update($f->user->id, $f->server->id, fn (ConversationState $s) => $s->runStatus = $status);
        A::page($f)->assertSeeHtml('wire:poll')->assertSee(__('minepilot::assistant.buttons.stop'));
    }

    $f->store()->update($f->user->id, $f->server->id, fn (ConversationState $s) => $s->runStatus = RunStatus::WaitingForUser);
    A::page($f)->assertDontSeeHtml('wire:poll');
});

test('test_plan_card_renders_working_click_handlers', function () {
    $f = A::make();
    $plan = assistantOpenPlan($f);

    A::page($f)->assertDontSeeHtml('@js(')->assertSeeHtml("approvePlan('".$plan->id."'");
});
