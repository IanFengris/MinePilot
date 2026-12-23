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
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\Contracts\ReportsTargetPath;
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
 * Installs a plugin or mod (params: source, project_id, version_id). project_id is chosen by the AI and for
 * the direct_url source IS the download URL, so the preview always shows the project and the resolved URL.
 * The download is pinned in the step's base hash. execute() resolves it
 * again, re-runs the compatibility check and refuses if anything changed since the preview.
 * Uses MC-11's SourceRegistry/CompatibilityChecker through ContentResolver.
 */
final class ContentInstallHandler implements StepHandler, ReportsTargetPath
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
        if (! $resolved->hasHash()) {
            $lines[] = __('minepilot::plans.risk_note.no_checksum');
        }

        // SECURITY: the approver must see what was asked for and where the file really comes from. Last, so a
        // long URL cannot push the warnings out of the capped summaries the AI and reviewer get.
        $lines[] = __('minepilot::plans.steps.content_install.project', ['project' => $this->visible(StepParams::of($step)->string('project_id'))]);
        $lines[] = __('minepilot::plans.steps.content_install.url', ['url' => $this->visible($resolved->version->downloadUrl)]);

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

        // SECURITY: validate() checked this at propose time; the file may have appeared since, and the
        // install has no file snapshot, so an existing jar must never be overwritten.
        $path = $this->files->path($resolved->path());
        if ($this->state->exists($server, $path)) {
            throw new InvalidPlan('content_exists');
        }

        try {
            $this->gateway->pullFromUrl($server, $resolved->version->downloadUrl, $resolved->directory, $resolved->version->fileName);
        } catch (GatewayFailure $e) {
            if ($e->reason !== 'unreachable') {
                throw $e;
            }
            // No answer in time: the node may still be downloading, so a delete that works now proves nothing.
            $this->discard($server, $path);
            throw new InvalidPlan('content_unconfirmed', ['path' => $path]);
        }

        // SECURITY: a download that does not match the source's hash is deleted again, not left in plugins/.
        // A file that cannot be read back is unchecked, so it goes too.
        try {
            $matches = $this->hashMatches($server, $path, $resolved);
        } catch (MinePilotException $e) {
            throw $this->discard($server, $path) ? $e : new InvalidPlan('content_unchecked', ['path' => $path]);
        }
        if ($matches === false) {
            throw $this->discard($server, $path)
                ? new InvalidPlan($resolved->hasHash() ? 'content_hash_mismatch' : 'content_not_archive')
                : new InvalidPlan('content_unchecked', ['path' => $path]);
        }

        return new StepOutcome(true, null, $resolved->path());
    }

    public function targetPath(PlanStep $step, StepOutcome $outcome): ?string
    {
        return $outcome->message === '' ? null : $this->files->path($outcome->message);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        $resolved = $this->resolve($step, $server);
        $path = $this->files->path($resolved->path());

        // Unreadable (too big for the gateway) is NOT a pass: it stays "unverified" for the user to confirm.
        return $this->state->exists($server, $path) && $this->hashMatches($server, $path, $resolved) === true;
    }

    /**
     * Compares the downloaded file with the strongest hash the source gave. Without a hash a jar or zip must at least
     * be an archive: some sources answer with an error page and HTTP 200.
     *
     * @return bool|null true = fine, false = wrong file, null = file too big to read back
     */
    private function hashMatches(Server $server, string $path, ResolvedContent $resolved): ?bool
    {
        $v = $resolved->version;
        $expected = match (true) {
            $v->sha512 !== null => ['sha512', $v->sha512],
            $v->sha256 !== null => ['sha256', $v->sha256],
            $v->sha1 !== null => ['sha1', $v->sha1],
            default => null,
        };
        if ($expected === null && ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jar', 'zip'], true)) {
            return true;
        }

        try {
            $content = $this->gateway->readFile($server, $path, (int) config($expected === null ? 'minepilot.max_file_read_bytes' : 'minepilot.content_hash_max_bytes'));
        } catch (FileTooLarge) {
            return $expected === null ? true : null; // far too big for an error page
        }

        return $expected === null ? str_starts_with($content, "PK\x03\x04") : hash_equals(strtolower($expected[1]), hash($expected[0], $content));
    }

    /** Percent-encodes spaces, control and non-ASCII bytes: no fake lines, bidi tricks or look-alike hosts. */
    private function visible(string $value): string
    {
        return (string) preg_replace_callback('/[^\x21-\x7E]/', static fn (array $m): string => rawurlencode($m[0]), $value);
    }

    /** @return bool false when the file is still there */
    private function discard(Server $server, string $path): bool
    {
        try {
            $this->gateway->deleteFiles($server, $this->files->parent($path), [$this->files->name($path)]);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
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
