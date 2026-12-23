<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Agents\RunRef;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Conversation\ConversationState;

/** Token usage per agent, from the counts the provider reported (ConversationState::$usageByAgent). */
final class TokenUsageSummary
{
    public function __construct(private readonly AgentLabels $labels)
    {
    }

    public function build(ConversationState $state): TokenUsageReport
    {
        $labels = $this->labels->forState($state);
        $agentIds = array_keys($state->usageByAgent);
        // The main agent first, the others in their recorded order.
        usort($agentIds, static fn (string $a, string $b): int => [$a !== RunRef::MAIN] <=> [$b !== RunRef::MAIN]);

        $rows = [];
        $total = new Usage(0, 0);
        foreach ($agentIds as $agentId) {
            $usage = $state->usageByAgent[$agentId];
            $rows[] = new UsageRow($agentId, $this->labels->resolve($labels, $agentId), $usage);
            $total = $total->plus($usage);
        }

        return new TokenUsageReport($rows, $total);
    }
}
