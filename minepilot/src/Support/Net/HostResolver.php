<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support\Net;

/** Turns a host name into the IP addresses a connection to it could reach (A and AAAA). */
interface HostResolver
{
    /** @return list<string> every address of the host; empty when it does not resolve */
    public function resolve(string $host): array;
}
