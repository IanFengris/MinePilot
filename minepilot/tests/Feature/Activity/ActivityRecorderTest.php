<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use MinePilot\Agents\RunRef;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Conversation\ActivityRecorder;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

function recorderRef(): array
{
    config(['cache.default' => 'array']);
    Cache::flush();
    $state = app(ConversationStore::class)->getOrCreate(1, 2);

    return [RunRef::of($state), $state];
}

test('test_start_and_finish_write_a_redacted_truncated_event', function () {
    [$ref] = recorderRef();
    $recorder = app(ActivityRecorder::class);

    $id = $recorder->start($ref, ActivityType::AiCall, 'Ask', str_repeat('a', 5000));
    expect($id)->not->toBeNull();
    $started = app(ConversationStore::class)->get(1, 2)->activity[0];
    expect($started->status)->toBe(ActivityStatus::Running)
        ->and(mb_strlen($started->input))->toBe((int) config('minepilot.tool_activity_io_max_chars'));

    expect($recorder->finish($ref, $id, 'done', new Usage(3, 4)))->toBeTrue();
    $done = app(ConversationStore::class)->get(1, 2)->activity[0];
    expect($done->status)->toBe(ActivityStatus::Completed)
        ->and($done->output)->toBe('done')
        ->and($done->usage->total())->toBe(7)
        ->and($done->endedAt)->not->toBeNull();
});

test('test_fail_marks_the_event_failed_and_a_second_close_changes_nothing', function () {
    [$ref] = recorderRef();
    $recorder = app(ActivityRecorder::class);
    $id = $recorder->start($ref, ActivityType::ToolCall, 'Tool');

    expect($recorder->fail($ref, $id, 'boom'))->toBeTrue()
        ->and($recorder->finish($ref, $id, 'late'))->toBeFalse();

    $event = app(ConversationStore::class)->get(1, 2)->activity[0];
    expect($event->status)->toBe(ActivityStatus::Failed)->and($event->output)->toBe('boom');
});

test('test_a_stale_run_or_deleted_conversation_is_not_written', function () {
    [$ref] = recorderRef();
    $recorder = app(ActivityRecorder::class);

    $stale = new RunRef($ref->userId, $ref->serverId, $ref->conversationId, 'other-run', $ref->agentId);
    expect($recorder->start($stale, ActivityType::AiCall, 'x'))->toBeNull()
        ->and(app(ConversationStore::class)->get(1, 2)->activity)->toBe([]);

    app(ConversationStore::class)->delete(1, 2);
    expect($recorder->start($ref, ActivityType::AiCall, 'x'))->toBeNull()
        ->and(app(ConversationStore::class)->get(1, 2))->toBeNull();
});
