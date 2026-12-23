<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Activity dashboard strings: minepilot::activity.*
return [
    'dashboard' => [
        'title' => 'Activity',
        'agents' => 'Agents',
        'timeline' => 'Timeline',
        'decisions' => 'Decisions',
        'files' => 'Files accessed',
        'changes' => 'Changes',
        'usage' => 'Token usage',
        'empty' => 'Nothing recorded yet.',
    ],
    'agents' => [
        'main' => 'Main agent',
        'events' => ':count events',
        'failed' => ':count failed',
        'running' => 'running',
    ],
    'timeline' => [
        'started' => 'Started at :time',
        'input' => 'Input',
        'output' => 'Output',
    ],
    'decisions' => [
        'source' => [
            'assistant' => 'Assistant',
            'reviewer' => 'Reviewer',
        ],
        'plan' => 'Plan: :title',
    ],
    'files' => [
        'count' => ':count calls',
        'failed' => ':count failed',
    ],
    'changes' => [
        'meta' => ':step · :time',
        'no_permission' => 'You need permission to read this file to see its diff.',
    ],
    'usage' => [
        'agent' => 'Agent',
        'input' => 'Input tokens',
        'output' => 'Output tokens',
        'total' => 'Total',
        'info' => 'For your information only. MinePilot sets no token limits.',
        'message' => ':input in · :output out tokens',
    ],
    'duration' => [
        'milliseconds' => ':count ms',
        'seconds' => ':count s',
        'minutes' => ':minutes min :seconds s',
    ],
];
