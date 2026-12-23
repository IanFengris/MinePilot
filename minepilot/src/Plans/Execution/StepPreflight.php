<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use App\Models\Server;
use App\Models\User;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\FileChangedSinceProposal;
use MinePilot\Exceptions\RedactedContentWrite;
use MinePilot\Exceptions\ServerInConflict;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepAccessChecker;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Checks that run immediately before a step writes (plan 8.5 steps 3.3 to 3.5): permissions again,
 * paths again, the file still equals what the user approved, and no redacted secret is written.
 * Only reads from the server.
 */
final class StepPreflight
{
    public function __construct(
        private readonly StepAccessChecker $access,
        private readonly ServerGateway $gateway,
    ) {
    }

    /** @throws \MinePilot\Exceptions\MinePilotException */
    public function check(User $user, Server $server, PlanStep $step, StepHandler $handler): void
    {
        $this->assertFree($server);

        // SECURITY: the same checker as propose and approve (AI keys, native keys incl. file.archive, power
        // action, PathGuard for every path), so a permission revoked after approval blocks the step.
        $this->access->assert($user, $server, $step, $handler);

        $this->assertUnchanged($server, $step, $handler);
        $this->assertNoRedactedContent($step);
    }

    /**
     * Compares the file with the approved base hash again. StepRunner calls this a second time after the
     * backup, because a full backup can take minutes (review R-2 S2).
     *
     * @throws FileChangedSinceProposal|ServerInConflict
     */
    public function recheck(Server $server, PlanStep $step, StepHandler $handler): void
    {
        $this->assertFree($server);
        $this->assertUnchanged($server, $step, $handler);
    }

    /** @throws ServerInConflict */
    private function assertFree(Server $server): void
    {
        // Read again: the plan may have waited minutes since the job loaded the server.
        if ($server->refresh()->isInConflictState()) {
            throw new ServerInConflict();
        }
    }

    /** @throws FileChangedSinceProposal */
    private function assertUnchanged(Server $server, PlanStep $step, StepHandler $handler): void
    {
        // Compared as a whole: these steps can have several targets, folders or files too big to read.
        if (in_array($step->type, [StepType::FileDelete, StepType::ContentRemove, StepType::ArchiveExtract], true)) {
            if ($step->baseSha256 === null || $handler->preview($step, $server)->baseSha256 !== $step->baseSha256) {
                throw new FileChangedSinceProposal(implode(', ', $handler->paths($step)));
            }

            return;
        }

        // A rename has two paths: whatever appeared under the new name since the approval must survive.
        if ($step->type === StepType::FileRename) {
            $target = $handler->paths($step)[1];
            if ($this->gateway->fileExists($server, $target)) {
                throw new FileChangedSinceProposal($target);
            }

            return;
        }

        $path = $handler->paths($step)[0] ?? null;
        if ($path === null || ! $step->type->isFileStep()) {
            return;
        }

        $exists = $this->gateway->fileExists($server, $path);

        if ($step->baseSha256 === null) {
            // No base hash: a new file must still be absent; an edit without a base hash cannot be trusted.
            if ($step->type === StepType::FileWrite || ($step->type === StepType::FileCreate && $exists)) {
                throw new FileChangedSinceProposal($path);
            }

            return;
        }

        if (! $exists || hash('sha256', $this->gateway->readFile($server, $path)) !== $step->baseSha256) {
            throw new FileChangedSinceProposal($path);
        }
    }

    /** @throws RedactedContentWrite */
    private function assertNoRedactedContent(PlanStep $step): void
    {
        $marker = (string) config('minepilot.redaction_marker');

        $params = $step->params; // a copy: the function takes a reference, which a readonly property refuses
        array_walk_recursive($params, static function (mixed $value) use ($marker): void {
            if (is_string($value) && str_contains($value, $marker)) {
                throw new RedactedContentWrite();
            }
        });
    }
}
