<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use MinePilot\Agents\StateTrimmer;
use MinePilot\Agents\SubagentCompletion;
use MinePilot\Agents\SubagentLaunch;
use MinePilot\Agents\SubagentLoop;
use MinePilot\Agents\SubagentRunner;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Jobs\FinishSubagentsJob;
use MinePilot\Jobs\JobHeartbeat;
use MinePilot\Jobs\QueueConfigCheck;
use MinePilot\Jobs\RunSubagentJob;
use MinePilot\Support\CacheKeys;
use MinePilot\Tests\Unit\Agents\SubagentFixtures;

// No Bus::fake() here: the real dispatcher and the real cache counter run; only the queue itself is faked.

/** @return array{SubagentFixtures, SubagentLaunch} two subagents, saved and queued */
function queuedTwo(): array
{
    Queue::fake();
    $f = new SubagentFixtures();
    $f->running();
    $launch = null;
    $f->store->update(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID, function (ConversationState $s) use ($f, &$launch): void {
        $spec = ['role_label' => 'A', 'instructions' => 'x', 'paths_hint' => []];
        $launch = $f->runner->start($s, [$spec, $spec]);
    });
    $f->runner->dispatch($launch);

    return [$f, $launch];
}

test('test_only_the_last_finished_subagent_queues_the_finish_job_and_a_double_report_counts_once', function () {
    [$f, $launch] = queuedTwo();
    Queue::assertPushed(RunSubagentJob::class, 2);

    $f->completion->done($launch->ref, $launch->token, 'sub-1', $launch->agentIds);
    $f->completion->done($launch->ref, $launch->token, 'sub-1', $launch->agentIds);
    Queue::assertNotPushed(FinishSubagentsJob::class);

    $f->completion->done($launch->ref, $launch->token, 'sub-2', $launch->agentIds);
    $f->completion->done($launch->ref, $launch->token, 'sub-2', $launch->agentIds);
    Queue::assertPushed(FinishSubagentsJob::class, 1);
});

test('test_failed_is_ignored_while_the_heartbeat_is_fresh_but_not_after_a_timeout', function () {
    [$f, $launch] = queuedTwo();
    app()->instance(SubagentLoop::class, $f->loop(Mockery::mock(MinePilot\Agents\Contracts\SubagentStepper::class)));
    app()->instance(SubagentCompletion::class, $f->completion);
    $job = $launch->jobs[0];
    $id = $launch->token.':sub-1';
    $f->heartbeat->beat($job->conversationId, $id);
    $running = fn (): ActivityStatus => $f->store->get(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID)->activity[0]->status;

    $job->failed(new MaxAttemptsExceededException('again'));
    expect($running())->toBe(ActivityStatus::Running);

    $job->failed(new TimeoutExceededException('dead'));
    expect($running())->toBe(ActivityStatus::Failed)
        ->and($f->heartbeat->isFresh($job->conversationId, $id))->toBeFalse();
});

test('test_a_queue_failure_rolls_the_spawn_back', function () {
    Queue::fake();
    $f = new SubagentFixtures();
    $f->running();
    $bus = Mockery::mock(Dispatcher::class);
    $bus->shouldReceive('dispatch')->andThrow(new RuntimeException('queue down'));
    $runner = new SubagentRunner($f->events, $f->completion, $bus, $f->store, new MinePilot\Support\Clock());
    $launch = null;
    $f->store->update(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID, function (ConversationState $s) use ($runner, &$launch): void {
        $launch = $runner->start($s, [['role_label' => 'A', 'instructions' => 'x', 'paths_hint' => []]]);
        $marker = MinePilot\Agents\SubagentMarkers::running($launch->token);
        $s->messages[] = new StoredMessage('m', MessageRole::Tool, $marker, now()->toImmutable(), [], 'call_1');
    });

    $runner->dispatch($launch);

    $state = $f->store->get(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID);
    expect($state->activity)->toBe([])
        ->and($state->messages[0]->text)->toBe(__('minepilot::agents.errors.not_started'))
        ->and($runner->isWaiting($state))->toBeFalse()
        ->and(Cache::has(CacheKeys::subagentPending($launch->ref->conversationId, $launch->ref->runId, $launch->token)))->toBeFalse();
});

test('test_events_of_an_older_run_do_not_block_the_current_run', function () {
    [$f] = queuedTwo();
    $state = $f->store->get(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID);
    expect($f->runner->isWaiting($state))->toBeTrue();

    $state->runId = 'another-run';
    expect($f->runner->isWaiting($state))->toBeFalse();
});

test('test_heartbeat_can_be_claimed_only_once', function () {
    $heartbeat = new JobHeartbeat();

    expect($heartbeat->claim('c', 'j'))->toBeTrue()->and($heartbeat->claim('c', 'j'))->toBeFalse();
    $heartbeat->clear('c', 'j');
    expect($heartbeat->claim('c', 'j'))->toBeTrue();
});

test('test_queue_check_warns_for_sync_and_a_short_retry_after', function () {
    config(['queue.default' => 'sync']);
    expect((new QueueConfigCheck())->warning())->not->toBeNull();

    config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 90]);
    expect((new QueueConfigCheck())->warning())->not->toBeNull();

    config(['queue.connections.database.retry_after' => 100000]);
    expect((new QueueConfigCheck())->warning())->toBeNull();
});

test('test_trimming_keeps_unanswered_calls_and_running_events', function () {
    config(['minepilot.activity_keep_events' => 1, 'minepilot.conversation_max_messages' => 1]);
    $now = now()->toImmutable();
    $state = ConversationState::create(1, 1, $now);
    $event = fn (string $id, ActivityStatus $s) => new ActivityEvent($id, 'main', null, ActivityType::ToolCall, 't', $s, $now);
    $state->activity = [$event('a', ActivityStatus::Running), $event('b', ActivityStatus::Completed), $event('c', ActivityStatus::Completed)];
    $state->messages = [
        new StoredMessage('1', MessageRole::User, 'q', $now),
        new StoredMessage('2', MessageRole::Assistant, '', $now, [new MinePilot\Ai\Dto\ToolCall('open', 'read_file', [])]),
        new StoredMessage('3', MessageRole::User, 'r', $now),
    ];
    $state->summarizedUntil = 3;

    (new StateTrimmer())->trim($state);

    expect(array_map(fn ($e) => $e->id, $state->activity))->toBe(['a'])
        ->and($state->messages[0]->id)->toBe('2')
        ->and($state->summarizedUntil)->toBe(2);
});

test('test_a_report_that_cannot_get_the_counter_lock_can_be_repeated', function () {
    Carbon\Carbon::setTestNow(); // Pelican freezes the clock; waiting for a lock would never time out
    [$f, $launch] = queuedTwo();
    $ref = $launch->ref;
    $lock = Cache::lock(CacheKeys::subagentPendingLock($ref->conversationId, $ref->runId, $launch->token), 60);
    expect($lock->get())->toBeTrue();

    expect(fn () => $f->completion->done($ref, $launch->token, 'sub-1', $launch->agentIds))
        ->toThrow(Illuminate\Contracts\Cache\LockTimeoutException::class);
    $lock->release();
    $f->completion->done($ref, $launch->token, 'sub-1', $launch->agentIds);
    $f->completion->done($ref, $launch->token, 'sub-2', $launch->agentIds);

    Queue::assertPushed(FinishSubagentsJob::class, 1);
});
