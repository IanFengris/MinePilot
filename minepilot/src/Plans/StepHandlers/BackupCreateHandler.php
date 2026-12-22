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
use MinePilot\Plans\BackupWaiter;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Contracts\StepOutcome;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepParams;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Creates a full Pelican backup (params: name) and waits until it is completed.
 * PlanService inserts this step automatically before major plans.
 */
final class BackupCreateHandler implements StepHandler
{
    private const PARAMS = ['name'];

    /** Letters, digits, space and _ . - : only; keeps the name harmless in every place it is shown. */
    private const NAME_PATTERN = '/^[\p{L}\p{N} _.\-:]+$/u';

    /** Used when config('minepilot.backup_name_max_length') is missing. */
    private const DEFAULT_MAX_LENGTH = 100;

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly BackupWaiter $waiter,
    ) {
    }

    public function type(): StepType
    {
        return StepType::BackupCreate;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::BackupManage];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return [];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        $name = StepParams::of($step)->allowOnly(self::PARAMS)->string('name');

        if (strlen($name) > (int) config('minepilot.backup_name_max_length', self::DEFAULT_MAX_LENGTH)) {
            throw new InvalidPlan('param_too_long', ['param' => 'name']);
        }
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidPlan('backup_name');
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        return new StepPreview(__('minepilot::plans.steps.backup_create.summary', [
            'name' => StepParams::of($step)->string('name'),
        ]));
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::None;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $backup = $this->waiter->complete(
            $server,
            $this->gateway->createBackup($server, StepParams::of($step)->string('name')),
        );

        return new StepOutcome(true, null, $backup->name, $backup->uuid);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        foreach ($this->gateway->listBackups($server) as $backup) {
            if ($backup->uuid === $outcome->backupUuid) {
                return $backup->isCompleted && $backup->isSuccessful;
            }
        }

        return false;
    }
}
