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
 * Replaces the full content of an existing file (params: path, content).
 * The preview records the sha256 of the current content; the executor refuses to write if it changed.
 */
final class FileWriteHandler implements StepHandler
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
        return StepType::FileWrite;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        // SECURITY: the preview shows the old content, so the user must also be allowed to read it.
        return [AiPermission::FileRead, AiPermission::FileWrite];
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

        if (! $this->state->exists($server, $path)) {
            throw new InvalidPlan('path_not_found', ['path' => $path]);
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        $params = StepParams::of($step);
        $path = $this->files->path($params->string('path'));
        $old = $this->gateway->readFile($server, $path);
        if (! mb_check_encoding($old, 'UTF-8')) {
            // The AI read it with "?" for every byte it cannot see and would write those back.
            throw new InvalidPlan('not_utf8', ['path' => $path]);
        }
        $diff = $this->diff->unified($path, $old, $this->content($step, $path, $old));
        $counts = $this->diff->counts($diff);

        return new StepPreview(
            __('minepilot::plans.steps.file_write.summary', ['path' => $path, 'added' => $counts['added'], 'removed' => $counts['removed']]),
            $diff,
            $this->state->sha256($old),
        );
    }

    /** The AI never sees Windows line endings, so a file that uses them keeps them; else every line would change. */
    private function content(PlanStep $step, string $path, string $old): string
    {
        $new = StepParams::of($step)->string('content', true);
        $windows = str_contains($old, "\r\n") && preg_match('/(?<!\r)\n/', $old) !== 1;

        if ($windows && ! str_contains($new, "\r")) {
            $new = str_replace("\n", "\r\n", $new);
            $this->files->assertContent($path, $new); // it grew, and verify() must still be able to read it
        }

        return $new;
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::FileSnapshot;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $params = StepParams::of($step);
        $path = $this->files->path($params->string('path'));
        $content = $this->content($step, $path, $this->gateway->readFile($server, $path));

        $this->gateway->writeFile($server, $path, $content);

        return new StepOutcome(true, $this->state->sha256($content), $path);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        $path = $this->files->path(StepParams::of($step)->string('path'));

        return $outcome->afterSha256 !== null && $this->state->sha256Of($server, $path) === $outcome->afterSha256;
    }
}
