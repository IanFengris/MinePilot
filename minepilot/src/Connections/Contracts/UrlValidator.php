<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\Contracts;

use MinePilot\Exceptions\UnsafeUrl;

/**
 * Decides whether a user-supplied base URL (Ollama) may be called.
 * TODO(MC-22): implement with the SafeHttp rules (DNS resolution, redirects, ports) and bind it
 * in the service provider instead of SchemeUrlValidator.
 */
interface UrlValidator
{
    /**
     * @param  bool  $allowPrivate  true when private/loopback targets are allowed (admin setting)
     *
     * @throws UnsafeUrl
     */
    public function assertSafe(string $url, bool $allowPrivate): void;
}
