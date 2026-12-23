<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

/** A parsed, size-checked propose_plan call: title, steps (not yet validated against the server) and exclusions. */
final readonly class PlanProposal
{
    /**
     * @param  list<PlanStep>  $steps
     * @param  list<string>  $exclusions
     */
    public function __construct(
        public string $title,
        public array $steps,
        public array $exclusions,
    ) {
    }
}
