<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use MinePilot\Enums\StepType;
use MinePilot\Models\ServerSettings;

/**
 * Puts a backup_create step at the top of a plan that contains a major step, when the server's
 * "full backup before major changes" setting is on (plan 8.4 step 3). Never touches the server.
 */
final class BackupStepInserter
{
    /** Longest part of the plan title used in the backup name. */
    private const TITLE_LENGTH = 50;

    /**
     * @param  list<PlanStep>  $steps
     * @return list<PlanStep> the same steps, or the steps with a backup step in front (re-indexed)
     */
    public function insert(array $steps, Server $server, string $title): array
    {
        if (! $this->needsBackup($steps) || ! $this->enabled($server)) {
            return $steps;
        }

        $backup = new PlanStep(0, StepType::BackupCreate, ['name' => $this->name($title)], __('minepilot::plans.auto_backup.reason'));
        $all = [$backup];
        foreach ($steps as $step) {
            $all[] = $step->withIndex(count($all));
        }

        return $all;
    }

    /** @param list<PlanStep> $steps */
    private function needsBackup(array $steps): bool
    {
        // A restore plan stands alone and is its own safety net; an AI-written first backup is kept as is.
        if ($steps[0]->type === StepType::BackupCreate) {
            return false;
        }

        $major = false;
        foreach ($steps as $step) {
            if ($step->type === StepType::BackupRestore) {
                return false;
            }
            $major = $major || $step->type->isMajor();
        }

        return $major;
    }

    private function enabled(Server $server): bool
    {
        $stored = ServerSettings::query()->where('server_id', $server->id)->value('full_backup_before_major');

        return $stored === null
            ? (bool) config('minepilot.snapshot_defaults.full_backup_before_major', true)
            : (bool) $stored;
    }

    /** A name that passes BackupCreateHandler's character rule whatever the AI put in the title. */
    private function name(string $title): string
    {
        $clean = trim((string) preg_replace('/[^\p{L}\p{N} _.\-:]+/u', '', $title));
        $clean = trim(mb_substr($clean, 0, self::TITLE_LENGTH));

        return __('minepilot::plans.auto_backup.name', [
            'title' => $clean === '' ? __('minepilot::plans.auto_backup.fallback_title') : $clean,
        ]);
    }
}
