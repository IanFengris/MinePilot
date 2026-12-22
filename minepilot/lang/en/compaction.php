<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Context meter and compaction strings: minepilot::compaction.*
return [
    'meter' => [
        'label' => 'Context',
        'usage' => ':used of :window tokens used (:percent%)',
        'status' => [
            'ok' => 'Plenty of room',
            'warn' => 'Getting full',
            'near' => 'Almost full; older messages will be summarised',
        ],
    ],
    'event' => [
        'title' => 'Conversation compacted',
        'output' => ':count older messages were summarised.',
    ],
    'transcript' => [
        'previous_summary' => 'Earlier summary:',
        'tool_call' => 'tool call',
    ],
];
