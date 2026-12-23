<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\RunStatus;

/**
 * Makes every main-agent step run exactly once. A step job carries the step number it was queued for; it may
 * run only while the stored counter still equals that number, and it advances the counter. A duplicate
 * delivery (queue redelivery, double resume) therefore finds the counter already moved and does nothing.
 * The counter also is the per-turn step cap (config max_steps_per_turn).
 */
final class StepClaims
{
    public function __construct(private readonly RunGuard $guard)
    {
    }

    public function claim(RunRef $ref, int $stepNumber): bool
    {
        try {
            $this->guard->mutate($ref, static function (ConversationState $state) use ($stepNumber): void {
                // Cancelling is allowed through: the step then sees cancelRequested and closes the run.
                $active = $state->runStatus === RunStatus::Running || $state->runStatus === RunStatus::Cancelling;
                if (! $active || $state->stepCounter !== $stepNumber) {
                    throw new StaleAgentRun();
                }
                $state->stepCounter = $stepNumber + 1;
            });
        } catch (StaleAgentRun) {
            return false;
        }

        return true;
    }
}
