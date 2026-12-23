<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\RunSubagentJob;
use MinePilot\Tests\Feature\Chat\ChatFixture;

test('test_a_pausing_tool_after_spawn_in_the_same_answer_is_skipped', function () {
    $f = ChatFixture::make();
    Bus::fake([RunSubagentJob::class]);
    $f->adapter->queue(new ChatResponse('', [
        new ToolCall('call_spawn', 'spawn_subagents', ['tasks' => [['role_label' => 'Logs', 'instructions' => 'analyse logs']]]),
        new ToolCall('call_read', 'request_read_access', ['paths' => ['a.txt'], 'reason' => 'x']),
    ], new Usage(10, 5), 'tool_use'));

    $f->chat()->sendMessage($f->user, $f->server, 'Look at this');

    $state = $f->state();
    $results = [];
    foreach ($state->messages as $message) {
        if ($message->role === MessageRole::Tool) {
            $results[$message->toolCallId] = $message->text;
        }
    }
    expect($state->pending)->toBeNull()
        ->and($state->runStatus)->toBe(RunStatus::Running)
        ->and($results['call_spawn'])->toContain('[subagents:running:')
        ->and($results['call_read'])->toBe(__('minepilot::chat.tools.skipped_waiting'))
        ->and($f->adapter->requests)->toHaveCount(1);
    Bus::assertDispatchedTimes(RunSubagentJob::class, 1);
});
