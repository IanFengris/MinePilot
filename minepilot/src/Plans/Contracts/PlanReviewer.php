<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Contracts;

use MinePilot\Plans\Plan;

/**
 * Optional second opinion on a plan (the ReviewerAgent of MC-15 implements it).
 * Must never mutate anything and never throw for an unreadable answer: return "concerns" instead.
 */
interface PlanReviewer
{
    public const VERDICT_OK = 'ok';
    public const VERDICT_CONCERNS = 'concerns';

    /** @return array{verdict: string, notes: list<string>} verdict is "ok" or "concerns" */
    public function review(Plan $plan): array;
}
