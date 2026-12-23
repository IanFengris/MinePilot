<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A rollback is not possible or stopped; $reason is a key of lang/en/history.php "errors". */
final class RollbackFailed extends MinePilotException
{
    /** @param array<string, string> $replace */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct('Rollback failed: '.$reason);
    }

    public function userMessage(): string
    {
        return __('minepilot::history.errors.'.$this->reason, $this->replace);
    }
}
