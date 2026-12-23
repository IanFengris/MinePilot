<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\User;
use MinePilot\Agents\Review\Contracts\ReviewerAi;
use MinePilot\Agents\Review\ReviewerInputBuilder;
use MinePilot\Agents\Review\ReviewerVerdictParser;
use MinePilot\Plans\Contracts\PlanReviewer;
use MinePilot\Plans\Plan;
use MinePilot\Support\PromptLibrary;
use Throwable;

/**
 * Second opinion on a plan (flow 8.4 step 4): one synchronous AI call with role AgentRole::Reviewer,
 * no tools, prompt reviewer.md. It never throws and never blocks: any failure becomes verdict
 * "concerns" with a note, because the user still decides on the plan card.
 */
final class ReviewerAgent implements PlanReviewer
{
    private const PROMPT = 'reviewer';

    public function __construct(
        private readonly ReviewerAi $ai,
        private readonly PromptLibrary $prompts,
        private readonly ReviewerInputBuilder $input,
        private readonly ReviewerVerdictParser $parser,
    ) {
    }

    public function review(Plan $plan, User $user): array
    {
        try {
            $text = $this->ai->ask($user, $this->prompts->get(self::PROMPT), $this->input->build($plan));
        } catch (Throwable) {
            return $this->concerns(__('minepilot::review.unavailable'));
        }

        return $this->parser->parse($text) ?? $this->concerns(__('minepilot::review.unreadable'));
    }

    /** @return array{verdict: string, notes: list<string>} */
    private function concerns(string $note): array
    {
        return ['verdict' => self::VERDICT_CONCERNS, 'notes' => [$note]];
    }
}
