<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Minecraft detection and egg mapping admin strings: minepilot::detection.*
return [
    'content_kind' => [
        'plugin' => 'Plugin',
        'mod' => 'Mod',
        'behavior_pack' => 'Behavior pack',
    ],
    'resource' => [
        'navigation_label' => 'MinePilot egg mappings',
        'navigation_group' => 'MinePilot',
        'model_label' => 'egg mapping',
        'plural_model_label' => 'egg mappings',
    ],
    'columns' => [
        'egg' => 'Egg',
        'software' => 'Software',
        'edition' => 'Edition',
        'enabled' => 'Enabled',
        'automatic' => 'Detected automatically',
    ],
    'form' => [
        'egg' => 'Egg',
        'software' => 'Minecraft software',
        'software_help' => 'Choose "Unknown" if this egg is not a Minecraft server. The AI page stays hidden for it.',
        'edition' => 'Edition',
        'enabled' => 'Enable AI Assistant for this egg',
        'enabled_help' => 'Servers of this egg get the AI Assistant page when this is on.',
        'notes' => 'Notes',
    ],
    'filters' => [
        'enabled' => 'Enabled',
    ],
    'actions' => [
        'enable_selected' => 'Enable selected',
        'disable_selected' => 'Disable selected',
    ],
    'notifications' => [
        'enabled' => 'Enabled :count mapping(s)',
        'disabled' => 'Disabled :count mapping(s)',
        'skipped_unknown' => 'Skipped :count mapping(s) with unknown software',
    ],
    'empty' => [
        'heading' => 'No eggs detected yet',
        'description' => 'A mapping is created automatically the first time a server of an egg is opened.',
    ],
];
