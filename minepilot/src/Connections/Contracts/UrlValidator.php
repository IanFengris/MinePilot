<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\Contracts;

use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Support\Net\VettedUrl;

/**
 * Decides whether a user-supplied base URL (Ollama) may be called.
 * Implemented by MinePilot\Support\Net\ResolvingUrlValidator (DNS resolution, numeric host forms,
 * ports, private ranges); MC-22's SafeHttp reuses it. Call it again right before every use.
 */
interface UrlValidator
{
    /**
     * @param  bool  $allowPrivate  true when private/loopback targets are allowed (admin setting)
     *
     * @throws UnsafeUrl
     */
    public function assertSafe(string $url, bool $allowPrivate): VettedUrl;
}
