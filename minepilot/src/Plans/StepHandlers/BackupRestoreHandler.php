<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\StepHandlers;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Str;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\BackupKind;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Contracts\StepOutcome;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepParams;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\BackupInfo;

/**
 * Restores a full Pelican backup (params: backup_uuid). Replaces the server files, so PlanService
 * only accepts it as the single step of a plan (its own approval). Needs the approving user, because
 * Pelican creates the download link for that user.
 */
final class BackupRestoreHandler implements StepHandler
{
    private const PARAMS = ['backup_uuid'];

    public function __construct(private readonly ServerGateway $gateway)
    {
    }

    public function type(): StepType
    {
        return StepType::BackupRestore;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::BackupRestore];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return [];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        StepParams::of($step)->allowOnly(self::PARAMS);
        $this->backup($step, $server);
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        $backup = $this->backup($step, $server);

        return new StepPreview(__('minepilot::plans.steps.backup_restore.summary', [
            'name' => $backup->name,
            'date' => $backup->createdAt?->format('Y-m-d H:i T') ?? '?', // equal plan titles give equal names
        ]));
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        // The backup being restored is the safety net; a new one would count against the Pelican backup limit.
        // BackupPolicy also skips the major-step full backup for restores (review R-2 S10).
        return BackupKind::None;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        if ($actor === null) {
            throw new InvalidPlan('restore_actor');
        }

        $backup = $this->backup($step, $server);
        $this->gateway->restoreBackup($server, $backup->uuid, $actor);

        return new StepOutcome(true, null, $backup->name, $backup->uuid);
    }

    /** Wings restores asynchronously after accepting the request, so "accepted" is what can be confirmed. */
    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        return $outcome->success && $outcome->backupUuid === StepParams::of($step)->string('backup_uuid');
    }

    /** @throws InvalidPlan unless the backup exists and finished successfully */
    private function backup(PlanStep $step, Server $server): BackupInfo
    {
        $uuid = StepParams::of($step)->string('backup_uuid');
        if (! Str::isUuid($uuid)) {
            throw new InvalidPlan('param_value', ['param' => 'backup_uuid']);
        }

        foreach ($this->gateway->listBackups($server) as $backup) {
            if ($backup->uuid === $uuid && $backup->isCompleted && $backup->isSuccessful) {
                return $backup;
            }
        }

        throw new InvalidPlan('backup_not_found');
    }
}
