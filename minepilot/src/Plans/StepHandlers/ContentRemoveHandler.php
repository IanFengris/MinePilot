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
use MinePilot\Plans\ContentDirectories;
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
 * Removes one plugin or mod file (params: path, e.g. "plugins/Foo.jar"). Only a .jar/.phar directly
 * inside plugins/ or mods/ is accepted; anything else must use file_delete. Needs a full backup, since a
 * jar is too big for a text snapshot.
 */
final class ContentRemoveHandler implements StepHandler
{
    private const PARAMS = ['path'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly StepFiles $files,
        private readonly FileState $state,
        private readonly ContentDirectories $directories,
    ) {
    }

    public function type(): StepType
    {
        return StepType::ContentRemove;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::ContentManage];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return [StepParams::of($step)->string('path')];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        StepParams::of($step)->allowOnly(self::PARAMS);
        $path = $this->target($step);

        if (! $this->directories->isContentFolder($this->files->parent($path))
            || ! $this->directories->isContentFileName($this->files->name($path))) {
            throw new InvalidPlan('content_path');
        }
        if (! $this->state->exists($server, $path)) {
            throw new InvalidPlan('path_not_found', ['path' => $path]);
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        $path = $this->target($step);

        return new StepPreview(
            __('minepilot::plans.steps.content_remove.summary', ['path' => $path]),
            null,
            $this->state->fingerprint($server, [$path]),
        );
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::Full;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $path = $this->target($step);
        $this->gateway->deleteFiles($server, $this->files->parent($path), [$this->files->name($path)]);

        return new StepOutcome(true, null, $path);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        return ! $this->state->exists($server, $this->target($step));
    }

    private function target(PlanStep $step): string
    {
        return $this->files->path(StepParams::of($step)->string('path'));
    }
}
