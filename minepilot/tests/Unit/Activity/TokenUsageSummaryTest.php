<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

require_once __DIR__.'/ActivityFixtures.php';

use MinePilot\Activity\DurationFormatter;
use MinePilot\Activity\TokenUsageSummary;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\ActivityType;

test('test_usage_lists_main_first_with_labels_and_total', function () {
    $state = activityState();
    $state->activity = [activityEvent('s', 'sub-1', ActivityType::Subagent, parent: 'main', title: 'Subagent: Logs')];
    $state->addUsage('sub-1', new Usage(10, 5));
    $state->addUsage('main', new Usage(100, 20));
    $state->addUsage('main', new Usage(50, 10));

    $report = app(TokenUsageSummary::class)->build($state);

    expect(array_map(fn ($r) => $r->agentId, $report->rows))->toBe(['main', 'sub-1'])
        ->and($report->rows[1]->label)->toBe('Subagent: Logs')
        ->and($report->rows[0]->usage->total())->toBe(180)
        ->and($report->total->inputTokens)->toBe(160)
        ->and($report->total->outputTokens)->toBe(35);
});

test('test_usage_is_empty_without_counts', function () {
    $report = app(TokenUsageSummary::class)->build(activityState());

    expect($report->rows)->toBe([])->and($report->total->total())->toBe(0);
});

test('test_duration_formatter_picks_a_readable_unit', function () {
    $f = app(DurationFormatter::class);

    expect($f->format(420))->toBe('420 ms')
        ->and($f->format(3200))->toBe('3.2 s')
        ->and($f->format(65000))->toBe('1 min 5 s');
});
