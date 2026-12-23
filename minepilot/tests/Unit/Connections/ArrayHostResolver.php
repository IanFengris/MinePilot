<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Connections;

use MinePilot\Support\Net\HostResolver;

/** HostResolver for tests: a fixed host => addresses map, no network. */
final class ArrayHostResolver implements HostResolver
{
    /** @param array<string, list<string>> $hosts */
    public function __construct(private readonly array $hosts = [])
    {
    }

    public function resolve(string $host): array
    {
        return $this->hosts[$host] ?? [];
    }
}
