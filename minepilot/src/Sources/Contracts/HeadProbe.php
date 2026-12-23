<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources\Contracts;

/** Sends one HEAD request to an untrusted URL with all SSRF protection (implemented on top of SafeHttp). */
interface HeadProbe
{
    /**
     * @return array{status: int, headers: array<array-key, mixed>}
     *
     * @throws \MinePilot\Exceptions\UnsafeUrl when the URL or a redirect target is not allowed
     */
    public function head(string $url): array;
}
