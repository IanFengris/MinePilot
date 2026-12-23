<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Kinds of mutating plan steps. Each one has a StepHandler. */
enum StepType: string
{
    case FileWrite = 'file_write';
    case FileCreate = 'file_create';
    case FileDelete = 'file_delete';
    case FileRename = 'file_rename';
    case ArchiveExtract = 'archive_extract';
    case ConsoleCommand = 'console_command';
    case Power = 'power';
    case BackupCreate = 'backup_create';
    case BackupRestore = 'backup_restore';
    case ContentInstall = 'content_install';
    case ContentRemove = 'content_remove';

    /** Used only if the config key is missing; the config is the source of truth. */
    private const DEFAULT_MAJOR = [
        'file_delete', 'archive_extract', 'content_install', 'content_remove', 'backup_restore',
    ];

    public function label(): string
    {
        return __('minepilot::enums.step_type.'.$this->value);
    }

    /** Major steps trigger an automatic full backup (config `major_step_types`). */
    public function isMajor(): bool
    {
        /** @var list<string> $major */
        $major = config('minepilot.major_step_types', self::DEFAULT_MAJOR);

        return in_array($this->value, $major, true);
    }

    public function isFileStep(): bool
    {
        return match ($this) {
            self::FileWrite, self::FileCreate, self::FileDelete, self::FileRename => true,
            default => false,
        };
    }
}
