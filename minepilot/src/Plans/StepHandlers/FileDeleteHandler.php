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
 * Deletes files or folders (params: paths). Destructive, so it asks for a full backup: a folder or a
 * big file cannot be rebuilt from a text snapshot.
 */
final class FileDeleteHandler implements StepHandler
{
    private const PARAMS = ['paths'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly StepFiles $files,
        private readonly FileState $state,
    ) {
    }

    public function type(): StepType
    {
        return StepType::FileDelete;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::FileDelete];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return StepParams::of($step)->stringList('paths');
    }

    public function validate(PlanStep $step, Server $server): void
    {
        StepParams::of($step)->allowOnly(self::PARAMS);

        $seen = [];
        foreach ($this->targets($step) as $path) {
            if (isset($seen[$path])) {
                throw new InvalidPlan('delete_duplicate', ['path' => $path]);
            }
            $seen[$path] = true;

            if (! $this->state->exists($server, $path)) {
                throw new InvalidPlan('path_not_found', ['path' => $path]);
            }
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        return new StepPreview(
            __('minepilot::plans.steps.file_delete.summary', ['paths' => implode(', ', $this->targets($step))]),
            null,
            $this->state->fingerprint($server, $this->targets($step)),
        );
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::Full;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        // The gateway deletes by folder + names, so group the targets by their parent folder.
        $byFolder = [];
        foreach ($this->targets($step) as $path) {
            $byFolder[$this->files->parent($path)][] = $this->files->name($path);
        }

        foreach ($byFolder as $folder => $names) {
            $this->gateway->deleteFiles($server, (string) $folder, $names);
        }

        return new StepOutcome(true, null, implode(', ', $this->targets($step)));
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        foreach ($this->targets($step) as $path) {
            if ($this->state->exists($server, $path)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> normalised root-relative targets */
    private function targets(PlanStep $step): array
    {
        return array_map(
            fn (string $raw): string => $this->files->path($raw),
            StepParams::of($step)->stringList('paths'),
        );
    }
}
