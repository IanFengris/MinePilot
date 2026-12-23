<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Context;

use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanStep;
use MinePilot\Security\SecretRedactor;

/**
 * A short text description of the plan that waits for the user, for the system prompt. SECURITY: step previews
 * hold the UNREDACTED old file content (decision 40), so diffs are never included; only the step summary and
 * reason, each redacted and cut. Reads nothing from the server.
 */
final class PlanDigest
{
    public function __construct(private readonly SecretRedactor $redactor)
    {
    }

    public function describe(Plan $plan): string
    {
        $lines = [__('minepilot::chat.state.open_plan', ['title' => $this->safe($plan->title), 'status' => $plan->status->label()])];

        foreach ($plan->steps as $step) {
            $lines[] = $this->stepLine($step);
        }
        if ($plan->exclusions !== []) {
            $lines[] = __('minepilot::chat.state.plan_exclusions', ['items' => $this->safe(implode(', ', $plan->exclusions))]);
        }

        return implode("\n", $lines);
    }

    private function stepLine(PlanStep $step): string
    {
        return __('minepilot::chat.state.plan_step', [
            'index' => $step->index + 1,
            'type' => $step->type->label(),
            'reason' => $this->safe($step->reason),
            'summary' => $this->safe($step->preview?->summary ?? ''),
        ]);
    }

    private function safe(string $text): string
    {
        return mb_substr($this->redactor->redactText($text), 0, (int) config('minepilot.chat_plan_digest_chars'));
    }
}
