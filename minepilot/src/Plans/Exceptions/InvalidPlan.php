<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Exceptions;

use MinePilot\Exceptions\MinePilotException;

/**
 * A plan proposal or one of its steps is not acceptable. $key is a key of lang/en/plans.php "errors".
 * The message is shown to the user and returned to the AI so it can fix the proposal.
 */
final class InvalidPlan extends MinePilotException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $key, public readonly array $replace = [])
    {
        parent::__construct('Invalid plan: '.$key);
    }

    /** Wraps a step problem with the step number and type so the AI knows which step to fix. */
    public static function forStep(int $index, string $type, MinePilotException $cause): self
    {
        return new self('step_failed', [
            'step' => $index + 1,
            'type' => $type,
            'reason' => $cause->userMessage(),
        ]);
    }

    public function userMessage(): string
    {
        return __('minepilot::plans.errors.'.$this->key, $this->replace);
    }
}
