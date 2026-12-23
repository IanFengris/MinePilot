<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Access\PathGuard;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Security\SecretRedactor;

/**
 * Path and content rules shared by the file-related step handlers: root-relative normalised paths
 * (ServerGateway convention), no root, no denied paths, no redaction placeholders, size limit.
 */
final class StepFiles
{
    /** Used when config('minepilot.max_file_read_bytes') is missing. */
    private const DEFAULT_MAX_BYTES = 512000;

    public function __construct(
        private readonly PathGuard $guard,
        private readonly SecretRedactor $redactor,
    ) {
    }

    /**
     * Normalised root-relative path of a file or folder (never the root itself).
     *
     * @throws PathNotAllowed|InvalidPlan
     */
    public function path(string $raw): string
    {
        // SECURITY: assertAllowed rejects traversal, NUL, backslashes, absolute paths and denied names.
        $path = $this->guard->assertAllowed($raw);
        if ($path === '') {
            throw new InvalidPlan('path_is_root');
        }

        return $path;
    }

    public function parent(string $path): string
    {
        $pos = strrpos($path, '/');

        return $pos === false ? '' : substr($path, 0, $pos);
    }

    public function name(string $path): string
    {
        $pos = strrpos($path, '/');

        return $pos === false ? $path : substr($path, $pos + 1);
    }

    public function join(string $folder, string $name): string
    {
        return $folder === '' ? $name : $folder.'/'.$name;
    }

    /** @throws InvalidPlan */
    public function assertContent(string $path, string $content): void
    {
        // SECURITY: a placeholder would overwrite a real secret with the text «redacted:…».
        if ($this->redactor->containsPlaceholder($content)) {
            throw new InvalidPlan('content_has_placeholder');
        }

        // The size limit equals the read limit so verify() can always read the file back.
        if (strlen($content) > (int) config('minepilot.max_file_read_bytes', self::DEFAULT_MAX_BYTES)) {
            throw new InvalidPlan('content_too_large', ['path' => $path]);
        }
    }
}
