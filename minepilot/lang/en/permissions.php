<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Subuser permission labels. Pelican builds the keys as
// "<translation prefix>.<group>_title", "<group>_desc" and "<group>_<permission>"
// (dashes become underscores), with prefix "minepilot::permissions" and group "minepilot".
return [
    'minepilot_title' => 'MinePilot',
    'minepilot_desc' => 'Permissions that control what the MinePilot AI assistant may do for this user on this server. Each one also requires the matching native permission.',
    'minepilot_use' => 'Open the AI Assistant page and chat.',
    'minepilot_file_read' => 'Let the AI read files and list folders (after approval).',
    'minepilot_file_write' => 'Let the AI change existing files (after approval).',
    'minepilot_file_create' => 'Let the AI create files and folders and extract archives (after approval).',
    'minepilot_file_delete' => 'Let the AI delete files (after approval).',
    'minepilot_console_read' => 'Let the AI read the server console and logs.',
    'minepilot_console_command' => 'Let the AI run Minecraft console commands (after approval).',
    'minepilot_content_manage' => 'Let the AI install, update and remove plugins and mods (after approval).',
    'minepilot_backup_manage' => 'Let the AI create full backups (after approval).',
    'minepilot_backup_restore' => 'Let the AI restore full backups (separate approval).',
    'minepilot_power' => 'Let the AI start, stop and restart the server (after approval).',
    'minepilot_player_manage' => 'Let the AI manage the whitelist, operators and bans (after approval).',
];
