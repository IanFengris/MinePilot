<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Plans;

use App\Models\Server;
use MinePilot\Plans\ContentResolver;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\ResolvedContent;

/** Returns a prepared ResolvedContent instead of asking MC-11's sources (their classes are not needed here). */
final class FakeContentResolver extends ContentResolver
{
    public ?ResolvedContent $result = null;

    public function __construct()
    {
        // Intentionally does not call the parent constructor.
    }

    public function resolve(Server $server, string $sourceKey, string $projectId, string $versionId): ResolvedContent
    {
        return $this->result ?? throw new InvalidPlan('content_version');
    }
}
