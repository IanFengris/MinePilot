<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Conversation\Context\ToolPairs;
use MinePilot\Enums\MessageRole;

test('test_a_tool_result_at_the_start_of_the_list_is_dropped', function () {
    $messages = [
        new Message(MessageRole::Tool, 'orphan', [], [], 'call_old'),
        new Message(MessageRole::User, 'Hi'),
    ];

    $repaired = (new ToolPairs())->repair($messages);

    expect($repaired)->toHaveCount(1)->and($repaired[0]->text)->toBe('Hi');
});

test('test_a_call_without_a_result_gets_a_placeholder_result_right_after_it', function () {
    $messages = [
        new Message(MessageRole::User, 'Hi'),
        new Message(MessageRole::Assistant, '', [], [new ToolCall('a', 'read_file', []), new ToolCall('b', 'read_file', [])]),
        new Message(MessageRole::Tool, 'result a', [], [], 'a'),
        new Message(MessageRole::Assistant, 'Done'),
    ];

    $repaired = (new ToolPairs())->repair($messages);

    expect($repaired[2]->toolCallId)->toBe('a')
        ->and($repaired[3]->role)->toBe(MessageRole::Tool)
        ->and($repaired[3]->toolCallId)->toBe('b')
        ->and($repaired[3]->text)->toBe(__('minepilot::chat.tools.interrupted'));
});

test('test_a_list_that_ends_with_the_assistant_gets_a_short_user_turn', function () {
    $messages = [new Message(MessageRole::User, 'Hi'), new Message(MessageRole::Assistant, '3 of 3 steps done')];

    $repaired = (new ToolPairs())->repair($messages);

    expect($repaired)->toHaveCount(3)
        ->and($repaired[2]->role)->toBe(MessageRole::User)
        ->and($repaired[2]->text)->toBe(__('minepilot::chat.context.continue'));
});

test('test_a_valid_list_is_left_alone', function () {
    $messages = [
        new Message(MessageRole::User, 'Hi'),
        new Message(MessageRole::Assistant, '', [], [new ToolCall('a', 'read_file', [])]),
        new Message(MessageRole::Tool, 'ok', [], [], 'a'),
    ];

    expect((new ToolPairs())->repair($messages))->toEqual($messages);
});
