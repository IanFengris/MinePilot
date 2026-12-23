<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

/** What SafeHttp got back after following (vetted) redirects. */
final readonly class SafeResponse
{
    /**
     * @param  array<string, string>  $headers  lower-case name => value (first value)
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
        public string $finalUrl,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
