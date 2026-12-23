<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Executor, backups, rollback, change history and server AI settings: minepilot::history.*
return [
    'page' => [
        'title' => 'AI change history',
        'settings_title' => 'AI settings',
        'backups_link' => 'Open Pelican backups',
    ],
    'columns' => [
        'time' => 'Time',
        'user' => 'User',
        'step' => 'Step',
        'path' => 'Path',
        'summary' => 'Summary',
        'summary_unreadable' => '(cannot be decrypted)',
        'summary_generic' => ':step (details need permission to read files)',
        'status' => 'Status',
    ],
    'actions' => [
        'view_diff' => 'View diff',
        'roll_back' => 'Roll back',
        'close' => 'Close',
        'force' => 'Roll back anyway',
    ],
    'diff' => [
        'heading' => 'Change: :summary',
        'empty' => 'No stored content to compare for this change.',
        'before' => 'Before the change',
        'after' => 'Current file',
        'unavailable' => 'The snapshot was removed by the retention rules.',
        'no_change' => 'The file is identical to the snapshot.',
        'did_not_exist' => 'The file did not exist before this change.',
        'not_readable' => 'The current file could not be read.',
    ],
    'rollback' => [
        'heading' => 'Roll back this change?',
        'description' => 'The file is restored to the state it had before MinePilot changed it. A new snapshot of the current state is stored first, so this can be undone.',
        'conflict_heading' => 'The file was changed after MinePilot edited it',
        'conflict_description' => 'Rolling back now overwrites those later edits. Roll back anyway only if you are sure.',
        'summary' => 'Rollback: :summary',
        'done' => 'The change was rolled back.',
        'failed' => 'The change could not be rolled back.',
        'auto_summary' => 'Automatic rollback: :done undone, :skipped could not be undone.',
    ],
    'errors' => [
        'conflict' => 'File was changed after MinePilot edited it (":path"). Use "Roll back anyway" to overwrite it.',
        'not_rollbackable' => 'This change cannot be rolled back (status: :status).',
        'no_snapshot' => 'No snapshot is available for this change (it may have been removed by the retention rules, or the step used a full backup). Full-backup restores are done on the Pelican backups page.',
        'snapshot_expired' => 'The snapshot of this change was removed by the retention rules.',
        'snapshot_damaged' => 'The snapshot of this change is damaged or cannot be decrypted, so nothing was rolled back.',
        'restore_mismatch' => 'The restored file does not match the snapshot, so the rollback was stopped.',
        'delete_failed' => '":path" could not be deleted, so the rollback was stopped.',
        'busy' => 'Another change is running on this server. Try again in a moment.',
        'step_failed' => 'Step failed: :detail',
        'step_already_attempted' => 'This step was already attempted in this run and is not repeated.',
        'permission_removed' => 'Permission was removed.',
        'unexpected' => 'An unexpected error stopped the run. Nothing further was changed.',
        'server_busy' => 'Another change is running on this server, so this plan did not start.',
    ],
    'backup' => [
        'name' => 'MinePilot :execution',
    ],
    'execution' => [
        'summary' => ':done of :total steps done.',
        'summary_failed' => ':done of :total steps done. Stopped at step :step: :reason',
        'summary_cancelled' => 'Stopped by you after :done of :total steps.',
        'summary_unverified' => ':done of :total steps done. Step :step ran but could not be verified, so the run stopped. Check the result.',
        'activity_step' => 'Step :index: :type',
        'activity_abandoned' => 'The run stopped unexpectedly',
    ],
    'settings' => [
        'saved' => 'Settings saved.',
        'owner_only' => 'Only the server owner can change these settings.',
        'retention_section' => 'Snapshot retention',
        'retention_days' => 'Keep snapshots for (days)',
        'retention_days_help' => 'Older file snapshots are deleted every day.',
        'max_mb' => 'Maximum snapshot storage (MB)',
        'max_mb_help' => 'When this is exceeded, the oldest snapshots are deleted first.',
        'backups_section' => 'Backups',
        'full_backup' => 'Add a visible full-backup step to plans with major steps',
        'full_backup_help' => 'MinePilot always takes a file snapshot before every file change and a verified full backup before major steps. This option only adds the backup as its own step to the plan.',
        'auto_rollback' => 'Roll back automatically when a plan fails',
        'auto_rollback_help' => 'Undoes the file changes of the failed run, as far as the files were not changed again meanwhile.',
        'snapshot_always' => 'File snapshots cannot be switched off.',
    ],
];
