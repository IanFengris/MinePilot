<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use MinePilot\Sources\DownloadUrlGuard;
use MinePilot\Support\Net\ResolvingUrlValidator;
use MinePilot\Tests\TestCase;
use MinePilot\Tests\Unit\Connections\ArrayHostResolver;

/** Shared setup for source tests: a download guard that resolves hosts from a fixed map, no network. */
abstract class SourceTestCase extends TestCase
{
    protected function guard(): DownloadUrlGuard
    {
        return new DownloadUrlGuard(new ResolvingUrlValidator(new ArrayHostResolver([
            'cdn.modrinth.com' => ['93.184.216.34'],
            'edge.forgecdn.net' => ['93.184.216.35'],
            'api.spiget.org' => ['93.184.216.36'],
            'hangar.papermc.io' => ['93.184.216.37'],
            'github.com' => ['93.184.216.38'],
            'files.example.com' => ['93.184.216.39'],
            'internal.example.com' => ['10.0.0.5'],
        ])));
    }
}
