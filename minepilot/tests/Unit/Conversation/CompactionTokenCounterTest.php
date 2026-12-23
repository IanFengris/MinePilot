<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Conversation\ContextMeterData;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Conversation\TokenCounter;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;

function meterModel(int $window): ModelInfo
{
    return new ModelInfo('m', 'M', ModelTier::Light, $window, false, true);
}

function meterState(string ...$texts): ConversationState
{
    $state = ConversationState::create(1, 2, CarbonImmutable::parse('2026-01-01T00:00:00Z'));
    foreach ($texts as $i => $text) {
        $state->messages[] = new StoredMessage('m'.$i, MessageRole::User, $text, CarbonImmutable::parse('2026-01-01T00:00:00Z'));
    }

    return $state;
}

beforeEach(function () {
    config(['minepilot.compaction_threshold' => 0.75, 'minepilot.response_reserve_tokens' => 1000]);
});

test('test_estimate_is_ceil_of_length_over_four', function () {
    $counter = new TokenCounter();

    expect($counter->estimate(''))->toBe(0)
        ->and($counter->estimate('abcd'))->toBe(1)
        ->and($counter->estimate('abcde'))->toBe(2);
});

test('test_ratio_uses_estimate_plus_reserve_when_no_provider_count', function () {
    $state = meterState(str_repeat('a', 4000));

    expect(round((new TokenCounter())->ratio($state, meterModel(4000)), 2))->toBeGreaterThanOrEqual(0.5);
    expect((new TokenCounter())->used($state))->toBeGreaterThanOrEqual(2000);
});

test('test_ratio_prefers_last_provider_input_tokens', function () {
    $state = meterState('hi');
    $state->messages[] = new StoredMessage('a', MessageRole::Assistant, 'ok', CarbonImmutable::now(), usage: new Usage(3000, 10));

    // 3000 reported + 1 for the answer itself + 1000 reserve
    expect((new TokenCounter())->used($state))->toBe(4001);
});

test('test_used_counts_messages_added_after_the_last_provider_answer', function () {
    $state = meterState('hi');
    $state->messages[] = new StoredMessage('a', MessageRole::Assistant, 'ok', CarbonImmutable::now(), usage: new Usage(3000, 10));
    $state->messages[] = new StoredMessage('t', MessageRole::Tool, str_repeat('a', 4000), CarbonImmutable::now(), toolCallId: 'c1');

    expect((new TokenCounter())->used($state))->toBeGreaterThanOrEqual(5000);
});

test('test_threshold_decision', function () {
    $counter = new TokenCounter();
    $big = meterState(str_repeat('a', 4 * 8000));
    $small = meterState('hi');

    expect($counter->needsCompaction($big, meterModel(10000)))->toBeTrue()
        ->and($counter->needsCompaction($small, meterModel(10000)))->toBeFalse();
});

test('test_meter_status_levels', function () {
    expect(ContextMeterData::statusFor(0.1))->toBe(ContextMeterData::STATUS_OK)
        ->and(ContextMeterData::statusFor(0.6))->toBe(ContextMeterData::STATUS_WARN)
        ->and(ContextMeterData::statusFor(0.75))->toBe(ContextMeterData::STATUS_NEAR);

    $data = ContextMeterData::from(meterState('hi'), meterModel(1600));
    expect($data->window)->toBe(1600)->and($data->used)->toBeGreaterThanOrEqual(1000)
        ->and($data->status)->toBe(ContextMeterData::STATUS_WARN);
});

test('test_attachments_count_until_a_provider_answer_includes_them', function () {
    $attached = static fn (int $tokens): StoredMessage => new StoredMessage('u', MessageRole::User, 'look', CarbonImmutable::now(), attachmentTokens: $tokens);
    $counter = new TokenCounter();
    $state = meterState('hi');
    $state->messages[] = $attached(5000);
    expect($counter->used($state, meterModel(40000)))->toBeGreaterThanOrEqual(6000);

    $state->messages[] = new StoredMessage('a', MessageRole::Assistant, 'ok', CarbonImmutable::now(), usage: new Usage(3000, 10));
    expect($counter->used($state, meterModel(40000)))->toBe(4001);

    // Never more than the quarter of the window that is really sent; 5000 of it are already in the provider's count.
    $state->messages[] = $attached(900000);
    expect($counter->used($state, meterModel(40000)))->toBeGreaterThanOrEqual(9000)->toBeLessThan(9100);
    expect(StoredMessage::fromArray($attached(7)->toArray())->attachmentTokens)->toBe(7);
});
test('test_an_answer_without_a_provider_count_does_not_reset_the_meter', function () {
    $answer = static fn (int $tokens): StoredMessage => new StoredMessage('a', MessageRole::Assistant, 'ok', CarbonImmutable::now(), usage: new Usage($tokens, 0));
    $counter = new TokenCounter();

    $state = meterState(str_repeat('x', 128000));
    $state->messages[] = $answer(0);
    expect($counter->used($state))->toBeGreaterThan(32000);

    $state->messages = [...$state->messages, $answer(50000), $answer(0)];
    expect($counter->used($state))->toBeGreaterThan(50000);
});
