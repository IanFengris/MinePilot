<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Access;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Context;
use MinePilot\Detection\MinecraftEnabledResolver;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\PowerAction;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Exceptions\ServerNotSupported;

/**
 * Single place that answers "may this user do X with the AI on this server" (plan rule 9.2).
 * Always requires BOTH the minepilot.* permission AND the matching native Pelican permissions.
 * Pelican's $user->can() already grants every custom permission to the owner and to admins
 * who may update the server, so no owner/admin special case lives here. Never mutates anything.
 */
final class AccessGuard
{
    public function __construct(
        private readonly PermissionMap $map,
        private readonly PathGuard $paths,
        private readonly MinecraftEnabledResolver $minecraft,
    ) {
    }

    /** True when the server's egg has an enabled EggMapping (created from egg metadata on first use). */
    public function isMinecraft(Server $server): bool
    {
        return $this->minecraft->isEnabled($server);
    }

    /** @throws ServerNotSupported */
    public function assertMinecraft(Server $server): void
    {
        if (! $this->isMinecraft($server)) {
            throw new ServerNotSupported();
        }
    }

    /**
     * Opens the AI page: Minecraft server plus AiPermission::Use.
     *
     * @throws ServerNotSupported|AccessDenied
     */
    public function assertCanUse(User $user, Server $server): void
    {
        $this->assert($user, $server, AiPermission::Use);
    }

    /** Non-throwing check (false on non-Minecraft servers too). */
    public function can(User $user, Server $server, AiPermission $permission): bool
    {
        return $this->isMinecraft($server) && $this->missing($user, $server, $permission) === null;
    }

    /** @throws ServerNotSupported|AccessDenied (carries the first missing permission key) */
    public function assert(User $user, Server $server, AiPermission $permission): void
    {
        $this->assertMinecraft($server);

        $missing = $this->missing($user, $server, $permission);
        if ($missing !== null) {
            throw new AccessDenied($missing);
        }
    }

    /**
     * Automatic detection and AI reads of a specific file: needs file_read AND the native
     * read permissions, and the path must not be denied. Private files stay private.
     */
    public function canRead(User $user, Server $server, string $path): bool
    {
        if (! $this->can($user, $server, AiPermission::FileRead)) {
            return false;
        }

        try {
            $this->paths->assertAllowed($path);
        } catch (PathNotAllowed) {
            return false;
        }

        return true;
    }

    /** @throws ServerNotSupported|AccessDenied|PathNotAllowed */
    public function assertCanRead(User $user, Server $server, string $path): void
    {
        $this->assert($user, $server, AiPermission::FileRead);
        $this->paths->assertAllowed($path);
    }

    /**
     * Native check for one power action (start, stop or restart) on top of AiPermission::Power.
     *
     * @throws ServerNotSupported|AccessDenied
     */
    public function assertCanPower(User $user, Server $server, PowerAction $action): void
    {
        $this->assertMinecraft($server);

        $missing = $this->firstMissing($user, $server, [
            $this->map->customKey(AiPermission::Power),
            ...$this->map->nativeForPower($action),
        ]);
        if ($missing !== null) {
            throw new AccessDenied($missing);
        }
    }

    /**
     * Every AI permission the user effectively has (own key AND native permissions).
     * Empty for non-Minecraft servers.
     *
     * @return list<AiPermission>
     */
    public function aiPermissionsFor(User $user, Server $server): array
    {
        if (! $this->isMinecraft($server)) {
            return [];
        }

        return array_values(array_filter(
            AiPermission::cases(),
            fn (AiPermission $permission): bool => $this->missing($user, $server, $permission) === null,
        ));
    }

    /** First missing permission key (own key first, then native), or null when all are held. */
    private function missing(User $user, Server $server, AiPermission $permission): ?string
    {
        return $this->firstMissing($user, $server, [
            $this->map->customKey($permission),
            ...$this->map->native($permission),
        ]);
    }

    /** @param list<string> $keys */
    private function firstMissing(User $user, Server $server, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! $this->holds($user, $server, $key)) {
                return $key;
            }
        }

        return null;
    }

    /** Whether the user holds this one permission key on the server right now. */
    public function holds(User $user, Server $server, string $key): bool
    {
        // SECURITY: Pelican memoizes permission answers in Laravel's Context, which is copied into queued jobs.
        // Without dropping them, a permission revoked after approval would still pass at execution (rule 9.2).
        $memo = "users.{$user->id}.servers.{$server->id}";
        Context::forget(["{$memo}.{$key}", "{$memo}:update"]);
        $server->unsetRelation('subusers');

        return $user->can($key, $server);
    }
}
