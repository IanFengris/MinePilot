<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\PlanNotApprovable;
use MinePilot\Jobs\ExecutePlanJob;
use MinePilot\Jobs\RunAgentStepJob;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanService;
use MinePilot\Tests\Feature\Chat\ChatFixture as F;
use MinePilot\Tests\Feature\Chat\HookedProviderAdapter;
use MinePilot\Tests\Feature\Plans\PlansFixture;
use MinePilot\Tools\Flow\ProposePlanTool;

/** Agent mode, one open plan and the pending plan card, as the orchestrator leaves them. */
function chatOpenPlan(F $f): Plan
{
    $f->base->gateway->put('plugins/x/config.yml', "a: 1\n");
    $f->chat()->setMode($f->user, $f->server, ChatMode::Agent);
    $state = $f->state();
    $plan = app(PlanService::class)->createFromProposal(
        $f->user,
        $f->server,
        PlansFixture::proposal([PlansFixture::step('file_write', ['path' => 'plugins/x/config.yml', 'content' => "a: 2\n"])]),
        ConversationRef::of($state),
    );
    $f->store()->update($f->user->id, $f->server->id, function ($s) use ($plan): void {
        $s->runStatus = RunStatus::WaitingForUser;
        $s->pending = new PendingInteraction('pending-1', PendingType::Plan, [
            ProposePlanTool::PAYLOAD_PLAN_ID => $plan->id,
            ProposePlanTool::PAYLOAD_HASH => $plan->hash,
        ], now()->toImmutable(), 'call_plan');
    });

    return $plan;
}

test('test_stop_while_the_provider_answers_drops_the_answer_and_runs_no_tool', function () {
    $f = F::make();
    $f->adapter->queueToolCall('request_read_access', ['paths' => ['a.txt'], 'reason' => 'x'], id: 'call_1');
    $chat = $f->chat();
    $f->useAdapter(new HookedProviderAdapter($f->adapter, fn () => $chat->stop($f->user, $f->server)));

    $chat->sendMessage($f->user, $f->server, 'Read a.txt');

    $state = $f->state();
    expect($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->cancelRequested)->toBeFalse()
        ->and($state->pending)->toBeNull()
        ->and($state->messages)->toHaveCount(1)
        ->and(array_map(fn ($e) => $e->type, $state->activity))->toContain(ActivityType::Stopped);
});

test('test_stop_before_the_job_starts_ends_the_run_without_calling_the_ai', function () {
    $f = F::make();
    Bus::fake([RunAgentStepJob::class]);
    $f->chat()->sendMessage($f->user, $f->server, 'Hi');
    $queued = null;
    Bus::assertDispatched(RunAgentStepJob::class, function (RunAgentStepJob $job) use (&$queued): bool {
        $queued = $job;

        return true;
    });
    expect($f->state()->runStatus)->toBe(RunStatus::Running);

    $f->chat()->stop($f->user, $f->server);
    expect($f->state()->runStatus)->toBe(RunStatus::Cancelling)->and($f->state()->cancelRequested)->toBeTrue();
    app()->call([$queued, 'handle']);

    expect($f->state()->runStatus)->toBe(RunStatus::Idle)->and($f->state()->cancelRequested)->toBeFalse()
        ->and($f->adapter->requests)->toBe([]);
});

test('test_stop_while_waiting_closes_the_question_and_cancels_the_plan', function () {
    $f = F::make();
    $plan = chatOpenPlan($f);

    $f->chat()->stop($f->user, $f->server);

    $state = $f->state();
    expect($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->pending)->toBeNull()
        ->and($state->plans[$plan->id]->status)->toBe(PlanStatus::Cancelled)
        ->and($state->messages[0]->toolCallId)->toBe('call_plan');
});

test('test_switching_to_ask_cancels_the_open_plan_and_answers_the_card', function () {
    $f = F::make();
    $plan = chatOpenPlan($f);
    $f->adapter->queueText('Understood, no changes.');

    $f->chat()->setMode($f->user, $f->server, ChatMode::Ask);

    $state = $f->state();
    expect($state->mode)->toBe(ChatMode::Ask)
        ->and($state->plans[$plan->id]->status)->toBe(PlanStatus::Cancelled)
        ->and($state->pending)->toBeNull()
        ->and($state->runStatus)->toBe(RunStatus::Idle);
});

test('test_approve_queues_the_execute_job_with_all_seven_ids_and_sets_executing', function () {
    $f = F::make();
    Bus::fake([ExecutePlanJob::class]);
    $plan = chatOpenPlan($f);
    $state = $f->state();

    $f->chat()->approvePlan($f->user, $f->server, ConversationRef::of($state), $plan->id, $plan->hash);

    Bus::assertDispatched(ExecutePlanJob::class, fn (ExecutePlanJob $job): bool => $job->userId === $f->user->id
        && $job->serverId === $f->server->id
        && $job->conversationId === $state->id
        && $job->runId === $state->runId
        && $job->planId === $plan->id
        && $job->planHash === $plan->hash
        && $job->executionId !== '');
    $after = $f->state();
    expect($after->runStatus)->toBe(RunStatus::Executing)
        ->and($after->version)->toBe($state->version + 1) // one write: a failed second one would block the chat
        ->and($after->pending)->toBeNull()
        ->and($after->plans[$plan->id]->status)->toBe(PlanStatus::Approved)
        ->and($after->messages[0]->toolCallId)->toBe('call_plan');
});

test('test_a_second_approve_click_is_refused_and_queues_nothing_more', function () {
    $f = F::make();
    Bus::fake([ExecutePlanJob::class]);
    $plan = chatOpenPlan($f);
    $ref = ConversationRef::of($f->state());
    $f->chat()->approvePlan($f->user, $f->server, $ref, $plan->id, $plan->hash);

    expect(fn () => $f->chat()->approvePlan($f->user, $f->server, $ref, $plan->id, $plan->hash))
        ->toThrow(PlanNotApprovable::class);
    Bus::assertDispatchedTimes(ExecutePlanJob::class, 1);
});

test('test_rejecting_a_plan_answers_the_card_and_lets_the_ai_ask_what_to_change', function () {
    $f = F::make();
    $plan = chatOpenPlan($f);
    $f->adapter->queueText('What should I change?');

    $f->chat()->rejectPlan($f->user, $f->server, ConversationRef::of($f->state()), $plan->id);

    $state = $f->state();
    expect($state->plans[$plan->id]->status)->toBe(PlanStatus::Rejected)
        ->and($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->messages[0]->text)->toContain('rejected')
        ->and($state->messages[1]->text)->toBe('What should I change?');
});

test('test_a_new_message_supersedes_the_open_plan_and_answers_the_card', function () {
    $f = F::make();
    $plan = chatOpenPlan($f);
    $f->adapter->queueText('New plan coming.');

    $f->chat()->sendMessage($f->user, $f->server, "and don't restart");

    $state = $f->state();
    expect($state->plans[$plan->id]->status)->toBe(PlanStatus::Superseded)
        ->and($state->pending)->toBeNull()
        ->and($state->messages[0]->toolCallId)->toBe('call_plan')
        ->and($state->messages[1]->text)->toBe("and don't restart");
});

test('test_new_conversation_deletes_the_old_one_and_starts_in_ask_mode', function () {
    $f = F::make();
    $f->chat()->setMode($f->user, $f->server, ChatMode::Agent);
    $old = $f->state();

    $new = $f->chat()->newConversation($f->user, $f->server);

    expect($new->id)->not->toBe($old->id)->and($new->mode)->toBe(ChatMode::Ask)->and($new->messages)->toBe([]);
});

test('test_set_model_accepts_auto_and_a_listed_model_but_not_a_stranger', function () {
    $f = F::make();

    $f->chat()->setModel($f->user, $f->server, 'test-model');
    expect($f->state()->modelSelection)->toBe('test-model');
    $f->chat()->setModel($f->user, $f->server, 'auto');
    expect($f->state()->modelSelection)->toBe('auto');

    expect(fn () => $f->chat()->setModel($f->user, $f->server, 'other-provider-model'))
        ->toThrow(MinePilot\Exceptions\InvalidChatInput::class);
});

test('test_compact_now_says_when_there_is_nothing_to_compact', function () {
    $f = F::make();
    $f->chat()->conversation($f->user, $f->server);

    expect($f->chat()->compactNow($f->user, $f->server))->toBe(MinePilot\Chat\CompactionOutcome::NothingToDo)
        ->and($f->adapter->requests)->toBe([]);
});

test('test_every_chat_action_checks_the_use_permission_first', function () {
    $f = F::make();
    $outsider = PlansFixture::user(PlansFixture::everythingWithout(AiPermission::Use));
    $ref = new ConversationRef('c', 'r');
    $calls = [
        fn () => $f->chat()->conversation($outsider, $f->server),
        fn () => $f->chat()->sendMessage($outsider, $f->server, 'Hi'),
        fn () => $f->chat()->answerReadRequest($outsider, $f->server, $ref, 'p', true),
        fn () => $f->chat()->answerModeSwitch($outsider, $f->server, $ref, 'p', true),
        fn () => $f->chat()->approvePlan($outsider, $f->server, $ref, 'p', 'h'),
        fn () => $f->chat()->rejectPlan($outsider, $f->server, $ref, 'p'),
        fn () => $f->chat()->setMode($outsider, $f->server, ChatMode::Agent),
        fn () => $f->chat()->setModel($outsider, $f->server, 'auto'),
        fn () => $f->chat()->stop($outsider, $f->server),
        fn () => $f->chat()->newConversation($outsider, $f->server),
        fn () => $f->chat()->compactNow($outsider, $f->server),
        fn () => $f->chat()->attachServerFile($outsider, $f->server, 'server.properties'),
        fn () => $f->chat()->previewSharedData($outsider, $f->server),
    ];

    foreach ($calls as $call) {
        expect($call)->toThrow(AccessDenied::class);
    }
    expect($f->store()->get($outsider->id, $f->server->id))->toBeNull();
});

test('test_a_second_stop_closes_a_run_whose_job_is_gone', function () {
    $f = F::make();
    Bus::fake([RunAgentStepJob::class]); // the job is lost: it never runs
    $f->chat()->sendMessage($f->user, $f->server, 'Hi');
    $queued = Bus::dispatched(RunAgentStepJob::class)->first();
    $f->store()->update($f->user->id, $f->server->id, function ($s): void {
        $s->subagents = ['sub-1' => [$s->messages[0]]];
    });

    $f->chat()->stop($f->user, $f->server);
    expect($f->state()->runStatus)->toBe(RunStatus::Cancelling);
    $f->chat()->stop($f->user, $f->server);

    $state = $f->state();
    expect($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->cancelRequested)->toBeFalse()
        ->and($state->subagents)->toBe([]) // left behind, Auto mode would keep picking a reasoning model
        ->and($state->runId)->not->toBe($queued->runId)
        ->and(array_map(fn ($e) => $e->type, $state->activity))->toContain(ActivityType::Stopped);

    app()->call([$queued, 'handle']); // a late job writes nothing
    expect($f->state()->version)->toBe($state->version)->and($f->adapter->requests)->toBe([]);
});

test('test_a_second_stop_during_an_execution_cancels_the_plan_and_frees_the_chat', function () {
    $f = F::make();
    Bus::fake([ExecutePlanJob::class]);
    $plan = chatOpenPlan($f);
    $f->chat()->approvePlan($f->user, $f->server, ConversationRef::of($f->state()), $plan->id, $plan->hash);

    $f->chat()->stop($f->user, $f->server);
    $f->chat()->stop($f->user, $f->server);

    $state = $f->state();
    expect($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->plans[$plan->id]->status)->toBe(PlanStatus::Cancelled);
});
