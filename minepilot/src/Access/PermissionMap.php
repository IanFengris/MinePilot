<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Access;

use MinePilot\Enums\AiPermission;
use MinePilot\Enums\PowerAction;

/**
 * Pure lookup: which native Pelican permissions an AiPermission additionally requires
 * (plan section 5.1). Never checks a user and never reads the database.
 */
final class PermissionMap
{
    /** Prefix Pelican stores custom subuser permissions under ("minepilot.<value>"). */
    public const CUSTOM_PREFIX = 'minepilot.';

    private const WEBSOCKET_CONNECT = 'websocket.connect';
    private const FILE_READ = 'file.read';
    private const FILE_READ_CONTENT = 'file.read-content';
    private const FILE_CREATE = 'file.create';
    private const FILE_UPDATE = 'file.update';
    private const FILE_DELETE = 'file.delete';
    private const FILE_ARCHIVE = 'file.archive';
    private const CONTROL_CONSOLE = 'control.console';
    private const CONTROL_START = 'control.start';
    private const CONTROL_STOP = 'control.stop';
    private const CONTROL_RESTART = 'control.restart';
    private const BACKUP_CREATE = 'backup.create';
    private const BACKUP_RESTORE = 'backup.restore';

    /**
     * Every native permission required in addition to the AI permission.
     * For Power this is all three power permissions; use nativeForPower() for one action.
     *
     * @return list<string>
     */
    public function native(AiPermission $permission): array
    {
        return match ($permission) {
            AiPermission::Use => [self::WEBSOCKET_CONNECT],
            AiPermission::FileRead => [self::FILE_READ, self::FILE_READ_CONTENT],
            AiPermission::FileWrite => [self::FILE_UPDATE],
            AiPermission::FileCreate => [self::FILE_CREATE],
            AiPermission::FileDelete => [self::FILE_DELETE],
            AiPermission::ConsoleRead => [self::FILE_READ_CONTENT],
            AiPermission::ConsoleCommand, AiPermission::PlayerManage => [self::CONTROL_CONSOLE],
            AiPermission::ContentManage => [self::FILE_CREATE, self::FILE_DELETE],
            AiPermission::BackupManage => [self::BACKUP_CREATE],
            AiPermission::BackupRestore => [self::BACKUP_RESTORE],
            AiPermission::Power => [self::CONTROL_START, self::CONTROL_STOP, self::CONTROL_RESTART],
        };
    }

    /**
     * Native permission for ONE power action (plan 5.1: "per action").
     *
     * @return list<string>
     */
    public function nativeForPower(PowerAction $action): array
    {
        return match ($action) {
            PowerAction::Start => [self::CONTROL_START],
            PowerAction::Stop => [self::CONTROL_STOP],
            PowerAction::Restart => [self::CONTROL_RESTART],
        };
    }

    /**
     * Native permissions for extracting an archive (FileCreate plus file.archive).
     *
     * @return list<string>
     */
    public function nativeForExtract(): array
    {
        return [...$this->native(AiPermission::FileCreate), self::FILE_ARCHIVE];
    }

    /** The key Pelican stores for an AI permission, e.g. "minepilot.file_read". */
    public function customKey(AiPermission $permission): string
    {
        return self::CUSTOM_PREFIX.$permission->value;
    }
}
