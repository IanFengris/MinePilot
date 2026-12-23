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
use MinePilot\Plans\DiffRenderer;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\FileState;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepFiles;
use MinePilot\Plans\StepParams;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Creates a new file (params: path, content) and any missing parent folders. Refuses to overwrite.
 * The preview has no base hash because the file must not exist; the executor treats a null base as
 * "must still not exist".
 */
final class FileCreateHandler implements StepHandler
{
    private const PARAMS = ['path', 'content'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly StepFiles $files,
        private readonly FileState $state,
        private readonly DiffRenderer $diff,
    ) {
    }

    public function type(): StepType
    {
        return StepType::FileCreate;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::FileCreate];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return [StepParams::of($step)->string('path')];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        $params = StepParams::of($step)->allowOnly(self::PARAMS);
        $path = $this->files->path($params->string('path'));
        $this->files->assertContent($path, $params->string('content', true));

        if ($this->state->exists($server, $path)) {
            throw new InvalidPlan('path_exists', ['path' => $path]);
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        $params = StepParams::of($step);
        $path = $this->files->path($params->string('path'));
        $content = $params->string('content', true);

        return new StepPreview(
            __('minepilot::plans.steps.file_create.summary', ['path' => $path, 'lines' => substr_count($content, "\n") + 1]),
            $this->diff->unified($path, '', $content),
            null,
        );
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        // Records "did not exist", so a rollback deletes the new file again.
        return BackupKind::FileSnapshot;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $params = StepParams::of($step);
        $path = $this->files->path($params->string('path'));
        $content = $params->string('content', true);

        $this->createParents($server, $this->files->parent($path));
        $this->gateway->writeFile($server, $path, $content);

        return new StepOutcome(true, $this->state->sha256($content), $path);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        $path = $this->files->path(StepParams::of($step)->string('path'));

        return $outcome->afterSha256 !== null && $this->state->sha256Of($server, $path) === $outcome->afterSha256;
    }

    /** Creates every missing folder from the top down, so the write cannot fail on a missing parent. */
    private function createParents(Server $server, string $folder): void
    {
        $current = '';
        foreach ($folder === '' ? [] : explode('/', $folder) as $segment) {
            if (! $this->state->exists($server, $this->files->join($current, $segment))) {
                $this->gateway->createDirectory($server, $current, $segment);
            }
            $current = $this->files->join($current, $segment);
        }
    }
}
