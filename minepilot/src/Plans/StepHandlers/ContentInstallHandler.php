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
use MinePilot\Exceptions\FileTooLarge;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Contracts\StepOutcome;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\ContentResolver;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\FileState;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\ResolvedContent;
use MinePilot\Plans\StepFiles;
use MinePilot\Plans\StepParams;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Installs a plugin or mod (params: source, project_id, version_id). The AI never supplies a URL: the
 * download comes from the content source and is pinned in the step's base hash. execute() resolves it
 * again, re-runs the compatibility check and refuses if anything changed since the preview.
 * Uses MC-11's SourceRegistry/CompatibilityChecker through ContentResolver.
 */
final class ContentInstallHandler implements StepHandler
{
    private const PARAMS = ['source', 'project_id', 'version_id'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly ContentResolver $resolver,
        private readonly StepFiles $files,
        private readonly FileState $state,
    ) {
    }

    public function type(): StepType
    {
        return StepType::ContentInstall;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::ContentManage];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return [];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        $resolved = $this->resolve($step, $server);

        // SECURITY: the destination goes through PathGuard like every other path.
        $path = $this->files->path($resolved->path());
        if (! $resolved->compatible) {
            throw new InvalidPlan('content_incompatible', ['reason' => implode(' ', $resolved->warnings)]);
        }
        if ($this->state->exists($server, $path)) {
            throw new InvalidPlan('content_exists');
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        $resolved = $this->resolve($step, $server);
        $lines = [__('minepilot::plans.steps.content_install.summary', [
            'file' => $resolved->version->fileName,
            'source' => $resolved->version->sourceKey,
            'folder' => $resolved->directory,
        ])];

        foreach ($resolved->warnings as $warning) {
            $lines[] = __('minepilot::plans.warnings.prefix', ['warning' => $warning]);
        }
        if (! $resolved->version->trusted) {
            $lines[] = __('minepilot::plans.risk_note.unverified_source');
        }

        return new StepPreview(implode("\n", $lines), null, $resolved->fingerprint());
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::None;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $resolved = $this->resolve($step, $server);

        // SECURITY: compatibility is checked again at execution, and the download must be the one the user saw.
        if ($step->baseSha256 === null || ! hash_equals($step->baseSha256, $resolved->fingerprint())) {
            throw new InvalidPlan('content_changed');
        }
        if (! $resolved->compatible) {
            throw new InvalidPlan('content_incompatible', ['reason' => implode(' ', $resolved->warnings)]);
        }

        $this->gateway->pullFromUrl($server, $resolved->version->downloadUrl, $resolved->directory, $resolved->version->fileName);

        return new StepOutcome(true, null, $resolved->path());
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        $resolved = $this->resolve($step, $server);
        $path = $this->files->path($resolved->path());

        return $this->state->exists($server, $path) && $this->hashMatches($server, $path, $resolved);
    }

    /** Compares the downloaded file with the source's hash when it gave one and the file is small enough to read. */
    private function hashMatches(Server $server, string $path, ResolvedContent $resolved): bool
    {
        $expected = $resolved->version;
        if ($expected->sha512 === null && $expected->sha1 === null) {
            return true;
        }

        try {
            $content = $this->gateway->readFile($server, $path);
        } catch (FileTooLarge) {
            return true; // existence is all that can be confirmed for big files
        }

        return $expected->sha512 !== null
            ? hash_equals(strtolower($expected->sha512), hash('sha512', $content))
            : hash_equals(strtolower((string) $expected->sha1), hash('sha1', $content));
    }

    private function resolve(PlanStep $step, Server $server): ResolvedContent
    {
        $params = StepParams::of($step)->allowOnly(self::PARAMS);

        return $this->resolver->resolve(
            $server,
            $params->string('source'),
            $params->string('project_id'),
            $params->string('version_id'),
        );
    }
}
