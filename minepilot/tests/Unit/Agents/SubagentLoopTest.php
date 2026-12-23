<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);


use MinePilot\Agents\StepOutcome;
use MinePilot\Agents\SubagentRunRef;
use MinePilot\Agents\SubagentTask;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Tests\Fakes\ScriptedSubagentStepper;
use MinePilot\Tests\Unit\Agents\SubagentFixtures;

const LOOP_TOKEN = 'tok';

/** Starts the event of sub-1 the way SubagentRunner does, and returns [ref, task]. */
function loopSetup(SubagentFixtures $f): array
{
    $state = $f->running();
    $task = new SubagentTask('sub-1', 'Logs', 'Read the latest log', ['logs']);
    $f->store->update(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID, fn (ConversationState $s) => $f->events->start($s, LOOP_TOKEN, $task));

    return [SubagentRunRef::fromState($state), $task];
}

function loopEvent(SubagentFixtures $f)
{
    $state = $f->store->get(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID);

    return $f->events->find($state, $f->events->eventId(LOOP_TOKEN, 'sub-1'));
}

test('test_loop_seeds_task_and_runs_until_done', function () {
    $f = new SubagentFixtures();
    [$ref, $task] = loopSetup($f);
    $stepper = (new ScriptedSubagentStepper())->script('sub-1', StepOutcome::Continue, StepOutcome::Continue, StepOutcome::Done);

    $f->loop($stepper)->run($ref, LOOP_TOKEN, $task);

    $state = $f->store->get($ref->userId, $ref->serverId);
    expect($stepper->calls)->toHaveCount(3)
        ->and($state->subagents['sub-1'])->toHaveCount(1)
        ->and($state->subagents['sub-1'][0]->text)->toContain('Read the latest log')->toContain('logs')
        ->and(loopEvent($f)->status)->toBe(ActivityStatus::Completed)
        ->and(loopEvent($f)->parentAgentId)->toBe('main');
});

test('test_waiting_is_treated_as_done', function () {
    $f = new SubagentFixtures();
    [$ref, $task] = loopSetup($f);

    $f->loop((new ScriptedSubagentStepper())->script('sub-1', StepOutcome::Waiting))->run($ref, LOOP_TOKEN, $task);

    expect(loopEvent($f)->status)->toBe(ActivityStatus::Completed);
});

test('test_failed_and_stopped_outcomes_are_recorded', function () {
    $f = new SubagentFixtures();
    [$ref, $task] = loopSetup($f);
    $f->loop((new ScriptedSubagentStepper())->script('sub-1', StepOutcome::Failed))->run($ref, LOOP_TOKEN, $task);
    expect(loopEvent($f)->status)->toBe(ActivityStatus::Failed);

    $f2 = new SubagentFixtures();
    [$ref2, $task2] = loopSetup($f2);
    $f2->loop((new ScriptedSubagentStepper())->script('sub-1', StepOutcome::Stopped))->run($ref2, LOOP_TOKEN, $task2);
    expect(loopEvent($f2)->status)->toBe(ActivityStatus::Cancelled);
});

test('test_step_cap_stops_an_endless_subagent', function () {
    $f = new SubagentFixtures();
    config(['minepilot.subagent_max_steps' => 3]);
    [$ref, $task] = loopSetup($f);
    $stepper = (new ScriptedSubagentStepper())->script('sub-1', ...array_fill(0, 10, StepOutcome::Continue));

    $f->loop($stepper)->run($ref, LOOP_TOKEN, $task);

    expect($stepper->calls)->toHaveCount(3)
        ->and(loopEvent($f)->status)->toBe(ActivityStatus::Failed)
        ->and(loopEvent($f)->output)->toContain('3');
});

test('test_stale_run_aborts_without_touching_the_new_conversation', function () {
    $f = new SubagentFixtures();
    [$ref, $task] = loopSetup($f);
    $f->store->update($ref->userId, $ref->serverId, fn (ConversationState $s) => $s->runId = 'newer-run');
    $before = $f->store->get($ref->userId, $ref->serverId);
    $stepper = new ScriptedSubagentStepper();

    $f->loop($stepper)->run($ref, LOOP_TOKEN, $task);

    $after = $f->store->get($ref->userId, $ref->serverId);
    expect($stepper->calls)->toBe([])
        ->and($after->version)->toBe($before->version)
        ->and($after->subagents)->toBe([])
        ->and(loopEvent($f)->status)->toBe(ActivityStatus::Running);
});

test('test_run_aborts_when_the_run_changes_between_steps', function () {
    $f = new SubagentFixtures();
    [$ref, $task] = loopSetup($f);
    $stepper = new ScriptedSubagentStepper(
        fn () => $f->store->update($ref->userId, $ref->serverId, fn (ConversationState $s) => $s->runId = 'newer-run'),
    );
    $stepper->script('sub-1', StepOutcome::Continue, StepOutcome::Continue);

    $f->loop($stepper)->run($ref, LOOP_TOKEN, $task);

    expect($stepper->calls)->toHaveCount(1)
        ->and(loopEvent($f)->status)->toBe(ActivityStatus::Running);
});

test('test_deleted_conversation_is_not_recreated', function () {
    $f = new SubagentFixtures();
    [$ref, $task] = loopSetup($f);
    $f->store->delete($ref->userId, $ref->serverId);

    $f->loop(new ScriptedSubagentStepper())->run($ref, LOOP_TOKEN, $task);

    expect($f->store->get($ref->userId, $ref->serverId))->toBeNull();
});

test('test_cancel_requested_stops_before_the_next_step', function () {
    $f = new SubagentFixtures();
    [$ref, $task] = loopSetup($f);
    $stepper = new ScriptedSubagentStepper(
        fn () => $f->store->update($ref->userId, $ref->serverId, fn (ConversationState $s) => $s->cancelRequested = true),
    );
    $stepper->script('sub-1', StepOutcome::Continue, StepOutcome::Continue);

    $f->loop($stepper)->run($ref, LOOP_TOKEN, $task);

    expect($stepper->calls)->toHaveCount(1)
        ->and(loopEvent($f)->status)->toBe(ActivityStatus::Cancelled);
});

test('test_concurrent_store_updates_keep_all_events', function () {
    $f = new SubagentFixtures();
    $state = $f->running();
    $ref = SubagentRunRef::fromState($state);
    $tasks = [];
    foreach ([1, 2, 3, 4] as $n) {
        $tasks[] = new SubagentTask('sub-'.$n, 'L'.$n, 'work '.$n);
        $f->store->update($ref->userId, $ref->serverId, fn (ConversationState $s) => $f->events->start($s, LOOP_TOKEN, end($tasks)));
    }

    // Interleaved writers: every subagent seeds and finishes through the lock, none overwrites another.
    $stepper = new ScriptedSubagentStepper();
    foreach ($tasks as $task) {
        $f->loop($stepper)->run($ref, LOOP_TOKEN, $task);
    }

    $final = $f->store->get($ref->userId, $ref->serverId);
    expect($final->activity)->toHaveCount(4)
        ->and(array_keys($final->subagents))->toBe(['sub-1', 'sub-2', 'sub-3', 'sub-4'])
        ->and(array_map(fn ($e) => $e->status, $final->activity))->each->toBe(ActivityStatus::Completed);
});
