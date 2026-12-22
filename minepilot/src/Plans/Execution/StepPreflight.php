<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Access\PathGuard;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\PowerAction;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\FileChangedSinceProposal;
use MinePilot\Exceptions\RedactedContentWrite;
use MinePilot\Exceptions\StepFailed;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\PlanStep;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Checks that run immediately before a step writes (plan 8.5 steps 3.3 to 3.5): permissions again,
 * paths again, the file still equals what the user approved, and no redacted secret is written.
 * Only reads from the server.
 */
final class StepPreflight
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly PathGuard $paths,
        private readonly ServerGateway $gateway,
    ) {
    }

    /** @throws \MinePilot\Exceptions\MinePilotException */
    public function check(User $user, Server $server, PlanStep $step, StepHandler $handler): void
    {
        $this->assertAccess($user, $server, $step, $handler);

        $paths = $handler->paths($step);
        foreach ($paths as $path) {
            $this->paths->assertAllowed($path);
        }

        $this->assertUnchanged($server, $step, $paths[0] ?? null);
        $this->assertNoRedactedContent($step);
    }

    private function assertAccess(User $user, Server $server, PlanStep $step, StepHandler $handler): void
    {
        foreach ($handler->requiredPermissions($step) as $permission) {
            // Power is checked per action below, because "power" maps to all three native keys.
            if ($permission === AiPermission::Power && $step->type === StepType::Power) {
                continue;
            }
            $this->access->assert($user, $server, $permission);
        }

        if ($step->type === StepType::Power) {
            $action = PowerAction::tryFrom((string) ($step->params['action'] ?? ''))
                ?? throw new StepFailed($step->type->label());
            $this->access->assertCanPower($user, $server, $action);
        }
    }

    /** @throws FileChangedSinceProposal */
    private function assertUnchanged(Server $server, PlanStep $step, ?string $path): void
    {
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

        array_walk_recursive($step->params, static function (mixed $value) use ($marker): void {
            if (is_string($value) && str_contains($value, $marker)) {
                throw new RedactedContentWrite();
            }
        });
    }
}
