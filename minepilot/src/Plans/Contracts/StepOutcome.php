<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Contracts;

use MinePilot\Server\Dto\ServerResources;

/** What a handler reports after execute(). Contains no file contents. */
final readonly class StepOutcome
{
    public function __construct(
        public bool $success,
        public ?string $afterSha256 = null,
        public string $message = '',
        public ?string $backupUuid = null,
        /** State right before a restart, so verify() can tell the new process from the old one. */
        public ?ServerResources $before = null,
    ) {
    }
}
