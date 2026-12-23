<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

require_once __DIR__.'/ActivityFixtures.php';

use MinePilot\Activity\ActivityTree;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

test('test_tree_is_empty_without_events', function () {
    expect(app(ActivityTree::class)->build(activityState()))->toBe([]);
});

test('test_tree_nests_subagents_under_main_with_status_and_duration', function () {
    $state = activityState();
    $state->activity = [
        activityEvent('a', offset: 0, seconds: 2),
        activityEvent('s1', 'sub-1', ActivityType::Subagent, ActivityStatus::Completed, 1, 5, 'main', title: 'Subagent: Logs'),
        activityEvent('t1', 'sub-1', ActivityType::ToolCall, ActivityStatus::Failed, 2, 1, 'main'),
        activityEvent('s2', 'sub-2', ActivityType::Subagent, ActivityStatus::Running, 1, null, 'main', title: 'Subagent: Plugins'),
    ];

    $nodes = app(ActivityTree::class)->build($state);

    expect(array_map(fn ($n) => [$n->agentId, $n->depth], $nodes))->toBe([['main', 0], ['sub-1', 1], ['sub-2', 1]])
        ->and($nodes[0]->label)->toBe(__('minepilot::activity.agents.main'))
        ->and($nodes[0]->status)->toBe(ActivityStatus::Completed)
        ->and($nodes[0]->durationMs)->toBe(2000)
        ->and($nodes[1]->label)->toBe('Subagent: Logs')
        ->and($nodes[1]->durationMs)->toBe(5000)
        ->and($nodes[1]->eventCount)->toBe(2)
        ->and($nodes[1]->failedCount)->toBe(1)
        ->and($nodes[2]->status)->toBe(ActivityStatus::Running)
        ->and($nodes[2]->durationMs)->toBeNull();
});

test('test_main_agent_is_failed_only_when_an_error_event_exists', function () {
    $state = activityState();
    $state->activity = [activityEvent('a', status: ActivityStatus::Failed)];
    expect(app(ActivityTree::class)->build($state)[0]->status)->toBe(ActivityStatus::Completed);

    $state->activity[] = activityEvent('e', type: ActivityType::Error, status: ActivityStatus::Failed, offset: 3);
    expect(app(ActivityTree::class)->build($state)[0]->status)->toBe(ActivityStatus::Failed);
});

test('test_main_agent_is_running_while_an_event_runs', function () {
    $state = activityState();
    $state->activity = [activityEvent('a', status: ActivityStatus::Running, seconds: null)];

    $node = app(ActivityTree::class)->build($state)[0];

    expect($node->status)->toBe(ActivityStatus::Running)->and($node->durationMs)->toBeNull();
});
