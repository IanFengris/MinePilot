<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

require_once __DIR__.'/ActivityFixtures.php';

use Carbon\CarbonImmutable;
use MinePilot\Activity\DecisionsSummary;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\DecisionSource;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\PlanStatus;
use MinePilot\Plans\Plan;

test('test_decisions_hold_assistant_texts_and_reviewer_notes_in_time_order', function () {
    $state = activityState();
    $t = CarbonImmutable::parse('2026-03-04T10:00:00Z');
    $state->messages = [
        new StoredMessage('u', MessageRole::User, 'please fix', $t),
        new StoredMessage('a1', MessageRole::Assistant, '', $t->addSeconds(1)),
        new StoredMessage('a2', MessageRole::Assistant, str_repeat('x', 1000), $t->addSeconds(5)),
    ];
    $state->plans['p'] = new Plan('p', 'Fix lag', [], [], PlanStatus::AwaitingApproval, 'h', ['Looks risky'], 1, $t->addSeconds(2));

    $items = app(DecisionsSummary::class)->build($state);

    expect($items)->toHaveCount(2)
        ->and($items[0]->source)->toBe(DecisionSource::Reviewer)
        ->and($items[0]->text)->toBe('Looks risky')
        ->and($items[0]->context)->toBe('Fix lag')
        ->and($items[1]->source)->toBe(DecisionSource::Assistant)
        ->and(mb_strlen($items[1]->text))->toBeLessThanOrEqual((int) config('minepilot.activity_decision_chars'));
});
