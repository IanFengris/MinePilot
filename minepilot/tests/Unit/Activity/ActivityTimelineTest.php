<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

require_once __DIR__.'/ActivityFixtures.php';

use MinePilot\Activity\ActivityTimeline;
use MinePilot\Enums\ActivityType;

test('test_timeline_is_sorted_by_start_and_names_the_agent', function () {
    $state = activityState();
    $state->activity = [
        activityEvent('late', offset: 10),
        activityEvent('sub', 'sub-1', ActivityType::Subagent, offset: 5, parent: 'main', title: 'Subagent: Logs'),
        activityEvent('early', offset: 0),
    ];

    $entries = app(ActivityTimeline::class)->build($state);

    expect(array_map(fn ($e) => $e->event->id, $entries))->toBe(['early', 'sub', 'late'])
        ->and($entries[1]->agentLabel)->toBe('Subagent: Logs')
        ->and($entries[0]->agentLabel)->toBe(__('minepilot::activity.agents.main'));
});
