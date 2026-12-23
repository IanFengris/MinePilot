<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/**
 * Permissions the owner can grant a subuser for the AI assistant (plan section 5.1).
 * Never replaces the native Pelican permission; both are always required.
 */
enum AiPermission: string
{
    case Use = 'use';
    case FileRead = 'file_read';
    case FileWrite = 'file_write';
    case FileCreate = 'file_create';
    case FileDelete = 'file_delete';
    case ConsoleRead = 'console_read';
    case ConsoleCommand = 'console_command';
    case ContentManage = 'content_manage';
    case BackupManage = 'backup_manage';
    case BackupRestore = 'backup_restore';
    case Power = 'power';
    case PlayerManage = 'player_manage';

    /**
     * @return list<string> every backing value, in declaration order
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return __('minepilot::enums.ai_permission.'.$this->value);
    }
}
