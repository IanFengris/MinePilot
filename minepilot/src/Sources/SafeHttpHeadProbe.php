<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Sources\Contracts\HeadProbe;
use MinePilot\Web\SafeHttp;

/** HeadProbe backed by MC-22's SafeHttp::head(string $url): array{status:int, headers:array}. */
final class SafeHttpHeadProbe implements HeadProbe
{
    public function __construct(private readonly SafeHttp $http)
    {
    }

    public function head(string $url): array
    {
        return $this->http->head($url);
    }
}
