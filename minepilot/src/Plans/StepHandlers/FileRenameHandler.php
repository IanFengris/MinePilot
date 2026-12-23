<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\StepHandlers;

use App\Models\Server;
use App\Models\User;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\BackupKind;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Contracts\StepOutcome;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\FileState;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepFiles;
use MinePilot\Plans\StepParams;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Renames a file or folder inside its own folder (params: from, to). The gateway renames by folder and
 * plain names, so a move to another folder is refused. The old and the new path are snapshotted like any file step; a folder or a file too big for a snapshot is protected by a full backup instead (taken on demand by BackupService).
 */
final class FileRenameHandler implements StepHandler
{
    private const PARAMS = ['from', 'to'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly StepFiles $files,
        private readonly FileState $state,
    ) {
    }

    public function type(): StepType
    {
        return StepType::FileRename;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::FileWrite];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        $params = StepParams::of($step);

        return [$params->string('from'), $params->string('to')];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        StepParams::of($step)->allowOnly(self::PARAMS);
        [$from, $to] = $this->targets($step);

        if ($this->files->parent($from) !== $this->files->parent($to)) {
            throw new InvalidPlan('rename_same_folder');
        }
        if ($from === $to) {
            throw new InvalidPlan('rename_same_name');
        }
        if (! $this->state->exists($server, $from)) {
            throw new InvalidPlan('path_not_found', ['path' => $from]);
        }
        if ($this->state->exists($server, $to)) {
            throw new InvalidPlan('path_exists', ['path' => $to]);
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        [$from, $to] = $this->targets($step);

        return new StepPreview(__('minepilot::plans.steps.file_rename.summary', ['from' => $from, 'to' => $to]));
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::None;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        [$from, $to] = $this->targets($step);
        $this->gateway->renameFile($server, $this->files->parent($from), $this->files->name($from), $this->files->name($to));

        return new StepOutcome(true, null, $from.' -> '.$to);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        [$from, $to] = $this->targets($step);

        return ! $this->state->exists($server, $from) && $this->state->exists($server, $to);
    }

    /** @return array{0: string, 1: string} */
    private function targets(PlanStep $step): array
    {
        $params = StepParams::of($step);

        return [$this->files->path($params->string('from')), $this->files->path($params->string('to'))];
    }
}
