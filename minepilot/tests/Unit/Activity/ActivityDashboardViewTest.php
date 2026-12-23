<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

require_once __DIR__.'/ActivityFixtures.php';

use Carbon\CarbonImmutable;
use MinePilot\Activity\ActivityDashboard;
use MinePilot\Activity\DurationFormatter;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Activity\ChangeItem;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;

test('test_dashboard_renders_collapsed_sections_from_state', function () {
    $state = activityState();
    $state->activity = [activityEvent('1', input: '{"path":"/server.properties"}')];
    $state->addUsage('main', new Usage(1200, 30));
    $change = new ChangeItem('c1', 'Edit motd', '/server.properties', 'Edit file', CarbonImmutable::now(), "--- a\n+++ b\n-old\n+new", null);

    $html = view('minepilot::components.activity-dashboard', [
        'dashboard' => app(ActivityDashboard::class)->build($state),
        'durations' => new DurationFormatter(),
        'timezone' => 'UTC',
        'changes' => [$change],
    ])->render();

    expect(substr_count($html, '<details'))->toBe(6)
        ->and($html)->not->toContain('<details open')
        ->and($html)->toContain('/server.properties')
        ->and($html)->toContain('Edit motd')
        ->and($html)->toContain('1,230');
});

test('test_message_usage_shows_tokens_only_when_known', function () {
    $now = CarbonImmutable::now();
    $with = new StoredMessage('m', MessageRole::Assistant, 'hi', $now, usage: new Usage(1500, 20));
    $without = new StoredMessage('n', MessageRole::Assistant, 'hi', $now);

    expect(view('minepilot::components.message-usage', ['message' => $with])->render())->toContain('1,500 in')
        ->and(trim(view('minepilot::components.message-usage', ['message' => $without])->render()))->toBe('');
});
