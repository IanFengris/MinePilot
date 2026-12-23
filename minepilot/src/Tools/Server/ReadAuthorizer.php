<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Access\AccessGuard;
use MinePilot\Access\PathGuard;
use MinePilot\Conversation\Exclusions;
use MinePilot\Enums\AiPermission;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Exceptions\ServerNotSupported;
use MinePilot\Tools\ToolContext;

/**
 * The three checks every file-reading tool runs, in this order: PathGuard, AccessGuard, read grant.
 * Never reads files itself.
 */
final class ReadAuthorizer
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly PathGuard $paths,
    ) {
    }

    /**
     * @return string the normalized, root-relative path the tool may read
     *
     * @throws PathNotAllowed|AccessDenied|ServerNotSupported|ReadGrantMissing|PathExcluded
     */
    public function authorize(ToolContext $context, string $path, AiPermission $permission = AiPermission::FileRead): string
    {
        $normalized = $this->paths->assertAllowed($path);
        $this->access->assert($context->user, $context->server, $permission);

        // SECURITY: an exclusion (set by the user, or by the plan the user approved) beats every read grant.
        if (Exclusions::matches($normalized, $context->state->exclusions)) {
            throw new PathExcluded($normalized);
        }

        // SECURITY: private files stay private until the user said yes (R3). Grants are per conversation.
        if (! $context->state->hasReadGrant($normalized)) {
            throw new ReadGrantMissing($normalized);
        }

        return $normalized;
    }

    /** Normalized path if the user may read it at all (valid, not denied, file_read held), else null. */
    public function readablePath(ToolContext $context, string $path): ?string
    {
        try {
            $normalized = $this->paths->assertAllowed($path);
        } catch (PathNotAllowed) {
            return null;
        }

        if (Exclusions::matches($normalized, $context->state->exclusions)) {
            return null;
        }

        return $this->access->canRead($context->user, $context->server, $normalized) ? $normalized : null;
    }

    /** False for entries the AI may not see: denied names such as .pelican*, and paths the user excluded. */
    public function isVisible(ToolContext $context, string $path): bool
    {
        if (Exclusions::matches($path, $context->state->exclusions)) {
            return false;
        }

        try {
            $this->paths->assertAllowed($path);
        } catch (PathNotAllowed) {
            return false;
        }

        return true;
    }

    /** Whether the user may read server files at all; used for names-only tools and detection. */
    public function mayReadFiles(ToolContext $context): bool
    {
        return $this->access->canRead($context->user, $context->server, '');
    }
}
