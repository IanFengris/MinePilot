<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Access\PathGuard;
use MinePilot\Access\PermissionMap;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\PowerAction;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Exceptions\ServerNotSupported;
use MinePilot\Plans\Contracts\StepHandler;

/**
 * Runs every access rule of one step: the handler's AI permissions (AccessGuard: AI key AND native
 * permission), the single power action, the extra native permission for archives, and PathGuard for
 * every path. Used at propose, approve and (by MC-09) execute. Never changes anything.
 */
final class StepAccessChecker
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly PathGuard $paths,
        private readonly PermissionMap $map,
    ) {
    }

    /**
     * @throws AccessDenied|PathNotAllowed|ServerNotSupported
     */
    public function assert(User $user, Server $server, PlanStep $step, StepHandler $handler): void
    {
        // SECURITY: losing access to MinePilot itself blocks an already approved plan too.
        $this->access->assertCanUse($user, $server);

        foreach ($handler->paths($step) as $path) {
            $this->paths->assertAllowed($path);
        }

        foreach ($handler->requiredPermissions($step) as $permission) {
            // Power maps to all three native keys; a power step is checked per action below.
            if ($permission === AiPermission::Power && $step->type === StepType::Power) {
                continue;
            }
            $this->access->assert($user, $server, $permission);
        }

        if ($step->type === StepType::Power) {
            // An unreadable action is checked against every power permission (strictest reading).
            $action = PowerAction::tryFrom((string) ($step->params['action'] ?? ''));
            foreach ($action === null ? PowerAction::cases() : [$action] as $each) {
                $this->access->assertCanPower($user, $server, $each);
            }
        }

        if ($step->type === StepType::ArchiveExtract) {
            $this->assertNative($user, $server, $this->map->nativeForExtract());
        }
    }

    /** @param list<string> $keys */
    private function assertNative(User $user, Server $server, array $keys): void
    {
        foreach ($keys as $key) {
            if (! $this->access->holds($user, $server, $key)) {
                throw new AccessDenied($key);
            }
        }
    }
}
