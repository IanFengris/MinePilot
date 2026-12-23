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
 * Extracts an archive into its own folder (params: path). Extraction can overwrite many files, so it
 * asks for a full backup. The native file.archive permission is checked by StepAccessChecker.
 */
final class ArchiveExtractHandler implements StepHandler
{
    private const PARAMS = ['path'];

    /** @var list<string> archive suffixes the daemon can decompress */
    private const EXTENSIONS = ['.zip', '.tar', '.tar.gz', '.tgz'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly StepFiles $files,
        private readonly FileState $state,
    ) {
    }

    public function type(): StepType
    {
        return StepType::ArchiveExtract;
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
        StepParams::of($step)->allowOnly(self::PARAMS);
        $path = $this->archive($step);

        if (! $this->hasArchiveExtension($path)) {
            throw new InvalidPlan('archive_type');
        }
        if (! $this->state->exists($server, $path)) {
            throw new InvalidPlan('path_not_found', ['path' => $path]);
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        $path = $this->archive($step);
        $folder = $this->files->parent($path);

        return new StepPreview(__('minepilot::plans.steps.archive_extract.summary', [
            'path' => $path,
            'folder' => $folder === '' ? __('minepilot::plans.diff.root') : $folder,
        ]), null, $this->state->fingerprint($server, [$path]));
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::Full;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $path = $this->archive($step);
        $this->gateway->decompress($server, $this->files->parent($path), $this->files->name($path));

        return new StepOutcome(true, null, $path);
    }

    /** Wings decompresses synchronously and fails loudly, so "the archive and its folder are still there" is all we can check. */
    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        $path = $this->archive($step);

        return $outcome->success && $this->state->exists($server, $path);
    }

    private function archive(PlanStep $step): string
    {
        return $this->files->path(StepParams::of($step)->string('path'));
    }

    private function hasArchiveExtension(string $path): bool
    {
        $lower = strtolower($path);
        foreach (self::EXTENSIONS as $extension) {
            if (str_ends_with($lower, $extension)) {
                return true;
            }
        }

        return false;
    }
}
