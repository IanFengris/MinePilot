<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Content sources (Modrinth, CurseForge, ...) strings: minepilot::sources.*
return [
    'names' => [
        'modrinth' => 'Modrinth',
        'curseforge' => 'CurseForge',
        'spiget' => 'Spiget (SpigotMC)',
        'hangar' => 'Hangar (PaperMC)',
        'github' => 'GitHub releases',
        'direct_url' => 'Direct URL',
    ],
    'author_user' => 'user #:id',
    'direct_summary' => 'Direct download link',
    'warnings' => [
        'software_unknown' => 'Could not verify the loader: the server software is not known.',
        'loader_unknown' => 'Could not verify the loader: the source does not say which loaders this file supports.',
        'loader_mismatch' => 'This file is for :loaders, but the server runs :software.',
        'server_version_unknown' => 'Could not verify the game version: the server version is not known.',
        'game_version_unknown' => 'Could not verify the game version: the source does not list supported versions.',
        'game_version_mismatch' => 'This file supports :supported, but the server runs :server.',
        'duplicate_file' => 'A file named :file is already installed.',
        'duplicate_name' => '":name" looks already installed (:file).',
        'manual_download' => 'Manual download required: the author or site does not allow automatic download.',
        'unsafe_download' => 'The download address is not a safe public address and was blocked.',
        'untrusted' => 'This file comes from an unverified source. Only install it if you trust the link.',
    ],
    'resource' => [
        'navigation_label' => 'MinePilot download sources',
        'navigation_group' => 'MinePilot',
        'model_label' => 'download source',
        'plural_model_label' => 'download sources',
    ],
    'columns' => [
        'source' => 'Source',
        'enabled' => 'Enabled',
        'api_key_set' => 'API key set',
    ],
    'form' => [
        'enabled' => 'Enabled',
        'enabled_help' => 'When off, the AI cannot search or install from this source.',
        'api_key' => 'API key',
        'api_key_help' => 'Required for CurseForge (get one in the CurseForge developer console). Stored encrypted. Leave empty to keep the saved key.',
    ],
    'notifications' => [
        'key_required' => 'CurseForge stays disabled until an API key is saved.',
    ],
    'empty' => [
        'heading' => 'No download sources yet',
        'description' => 'Run the MinePilot seeder to create the default sources.',
    ],
];
