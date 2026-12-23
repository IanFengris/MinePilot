<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

/** The account behind a verified ID token. `subject` identifies the account; email is for display only. */
final readonly class VerifiedIdentity
{
    public function __construct(public string $subject, public ?string $email)
    {
    }
}
