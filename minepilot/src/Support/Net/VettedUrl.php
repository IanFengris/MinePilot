<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support\Net;

/** A URL that passed vetting: the connection target (one public address) is fixed here. */
final readonly class VettedUrl
{
    public function __construct(
        public string $scheme,
        public string $host,
        public int $port,
        public string $ip,
    ) {
    }

    /** True when the host is already an IP literal, so there is no DNS answer to pin. */
    public function hostIsLiteral(): bool
    {
        return filter_var($this->host, FILTER_VALIDATE_IP) !== false;
    }
}
