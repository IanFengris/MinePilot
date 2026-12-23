<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

require_once __DIR__.'/ActivityFixtures.php';

use MinePilot\Activity\FilesAccessed;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

test('test_files_accessed_counts_paths_of_tool_calls', function () {
    $state = activityState();
    $state->activity = [
        activityEvent('1', input: '{"path":"/server.properties"}'),
        activityEvent('2', input: '{"path":"/plugins","depth":2}', offset: 1),
        activityEvent('3', input: '{"path":"/server.properties","start":5}', status: ActivityStatus::Failed, offset: 2),
        activityEvent('4', input: '{"query":"no path here"}', offset: 3),
        activityEvent('5', type: ActivityType::AiCall, input: '{"path":"/ignored"}', offset: 4),
        activityEvent('6', input: '{"path":"/cut', offset: 5),
    ];

    $files = app(FilesAccessed::class)->build($state);

    expect($files)->toHaveCount(2)
        ->and($files[0]->path)->toBe('/server.properties')
        ->and($files[0]->count)->toBe(2)
        ->and($files[0]->failedCount)->toBe(1)
        ->and($files[1]->path)->toBe('/plugins');
});

test('test_files_accessed_decodes_escaped_paths', function () {
    $state = activityState();
    $state->activity = [activityEvent('1', input: '{"path":"/a \"b\"/c\u00e9","x":1}')];

    expect(app(FilesAccessed::class)->build($state)[0]->path)->toBe('/a "b"/cé');
});
