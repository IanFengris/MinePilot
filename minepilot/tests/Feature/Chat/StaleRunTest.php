<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use MinePilot\Agents\AgentOrchestrator;
use MinePilot\Agents\StepOutcome;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\AgentResumer;
use MinePilot\Jobs\FinishSubagentsJob;
use MinePilot\Jobs\RunAgentStepJob;
use MinePilot\Tests\Feature\Chat\ChatFixture as F;

/** A step job that was queued for the conversation as it is right now, but not run yet. */
function chatQueuedStep(F $f): RunAgentStepJob
{
    Bus::fake([RunAgentStepJob::class]);
    $f->chat()->sendMessage($f->user, $f->server, 'Hi');
    $queued = null;
    Bus::assertDispatched(RunAgentStepJob::class, function (RunAgentStepJob $job) use (&$queued): bool {
        $queued = $job;

        return true;
    });

    return $queued;
}

test('test_a_late_job_never_recreates_a_deleted_conversation', function () {
    $f = F::make();
    $f->adapter->queueText('never used');
    $job = chatQueuedStep($f);
    $f->store()->delete($f->user->id, $f->server->id);

    app()->call([$job, 'handle']);

    expect($f->store()->get($f->user->id, $f->server->id))->toBeNull()
        ->and($f->adapter->requests)->toBe([]);
});

test('test_a_late_job_does_not_touch_a_newer_conversation', function () {
    $f = F::make();
    $f->adapter->queueText('never used');
    $job = chatQueuedStep($f);
    $newer = $f->chat()->newConversation($f->user, $f->server);

    app()->call([$job, 'handle']);

    $after = $f->state();
    expect($after->id)->toBe($newer->id)
        ->and($after->version)->toBe($newer->version)
        ->and($after->messages)->toBe([])
        ->and($f->adapter->requests)->toBe([]);
});

test('test_a_job_for_an_older_run_of_the_same_conversation_does_nothing', function () {
    $f = F::make();
    $f->adapter->queueText('answer to the second message');
    $old = chatQueuedStep($f); // first run, never executed
    $f->store()->update($f->user->id, $f->server->id, fn ($s) => $s->runStatus = RunStatus::Idle);
    $f->chat()->sendMessage($f->user, $f->server, 'Second message'); // faked too, new run id

    app()->call([$old, 'handle']);

    expect($f->adapter->requests)->toBe([]);
});

test('test_the_same_step_job_delivered_twice_runs_once', function () {
    $f = F::make();
    $f->adapter->queueText('one answer');
    $job = chatQueuedStep($f);

    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    expect($f->adapter->requests)->toHaveCount(1)->and($f->state()->messages)->toHaveCount(2);
});

test('test_the_orchestrator_aborts_for_a_stale_run_without_writing_anything', function () {
    $f = F::make();
    $state = $f->chat()->conversation($f->user, $f->server);

    $outcome = app(AgentOrchestrator::class)->step($f->user->id, $f->server->id, $state->id, 'another-run', 'main', AgentRole::Main);

    expect($outcome)->toBe(StepOutcome::Stopped)->and($f->state()->version)->toBe($state->version);
});

test('test_resuming_a_stale_or_stopped_run_queues_nothing', function () {
    $f = F::make();
    $state = $f->chat()->conversation($f->user, $f->server);
    Bus::fake([RunAgentStepJob::class]);

    app(AgentResumer::class)->resume($f->user->id, $f->server->id, 'gone', $state->runId);
    app(AgentResumer::class)->resume($f->user->id, $f->server->id, $state->id, 'old-run');
    $f->store()->update($f->user->id, $f->server->id, fn ($s) => $s->cancelRequested = true);
    app(AgentResumer::class)->resume($f->user->id, $f->server->id, $state->id, $state->runId);

    Bus::assertNotDispatched(RunAgentStepJob::class);
});

test('test_resuming_a_finished_plan_run_queues_the_next_step_for_the_same_run', function () {
    $f = F::make();
    $state = $f->chat()->conversation($f->user, $f->server);
    Bus::fake([RunAgentStepJob::class]);

    app(AgentResumer::class)->resume($f->user->id, $f->server->id, $state->id, $state->runId);

    Bus::assertDispatched(RunAgentStepJob::class, fn (RunAgentStepJob $job): bool => $job->conversationId === $state->id && $job->runId === $state->runId);
    expect($f->state()->runStatus)->toBe(RunStatus::Running);
});

test('test_a_stop_between_the_reports_and_the_next_step_still_closes_the_run', function () {
    $f = F::make();
    $state = $f->chat()->conversation($f->user, $f->server);
    $f->store()->update($f->user->id, $f->server->id, function ($s): void {
        $s->runStatus = RunStatus::Cancelling;
        $s->cancelRequested = true;
    });

    app(AgentResumer::class)->resume($f->user->id, $f->server->id, $state->id, $state->runId);

    expect($f->state()->runStatus)->toBe(RunStatus::Idle)->and($f->state()->cancelRequested)->toBeFalse();
});

test('test_a_step_that_cannot_be_queued_ends_the_run_with_a_message', function () {
    $f = F::make();
    config(['queue.default' => 'broken', 'queue.connections.broken' => ['driver' => 'none']]);

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    expect($f->state()->runStatus)->toBe(RunStatus::Failed)
        ->and($f->state()->messages[1]->text)->toBe(__('minepilot::chat.errors.step_not_queued'));
});

test('test_a_failed_report_delivery_ends_the_run', function () {
    $f = F::make();
    $state = $f->chat()->conversation($f->user, $f->server);
    $f->store()->update($f->user->id, $f->server->id, fn ($s) => $s->runStatus = RunStatus::Running);

    (new FinishSubagentsJob($f->user->id, $f->server->id, $state->id, $state->runId, 't', []))->failed(new RuntimeException('x'));

    expect($f->state()->runStatus)->toBe(RunStatus::Failed);
});
