<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents\Review\Contracts;

use App\Models\User;
use MinePilot\Exceptions\ProviderError;

/** The single AI round trip of the reviewer (no tools). Exists so tests can script the answer. */
interface ReviewerAi
{
    /**
     * @return string the model's raw text answer
     *
     * @throws \MinePilot\Agents\Review\ReviewerUnavailable when the user has no AI connection
     * @throws ProviderError
     */
    public function ask(User $user, string $systemPrompt, string $input): string;
}
