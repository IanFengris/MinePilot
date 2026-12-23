<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Context;

use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ReadGrant;

/**
 * The structured state block (plan 8.2 step 3): mode, exclusions, read grants and the open plan. It is
 * re-injected from the state on every step, so none of it can be lost or altered by a compaction summary.
 */
final class StateBlock
{
    public function __construct(private readonly PlanDigest $plans)
    {
    }

    public function build(ConversationState $state): string
    {
        $lines = [
            __('minepilot::chat.context.state_header'),
            __('minepilot::chat.state.mode', ['mode' => $state->mode->label()]),
            __('minepilot::chat.state.exclusions', ['items' => $this->list($state->exclusions)]),
            __('minepilot::chat.state.grants', ['items' => $this->list($this->grantedPaths($state))]),
        ];

        $plan = $state->openPlan();
        if ($plan !== null) {
            $lines[] = $this->plans->describe($plan);
        }

        return implode("\n", $lines);
    }

    /** @return list<string> */
    private function grantedPaths(ConversationState $state): array
    {
        $paths = [];
        foreach ($state->readGrants as $grant) {
            /** @var ReadGrant $grant */
            foreach ($grant->paths as $path) {
                $paths[$path] = true;
            }
        }

        return array_map('strval', array_keys($paths));
    }

    /** @param list<string> $items */
    private function list(array $items): string
    {
        if ($items === []) {
            return __('minepilot::chat.context.none');
        }

        $max = (int) config('minepilot.chat_state_block_max_items');

        return implode(', ', array_slice($items, 0, $max)).(count($items) > $max ? ', …' : '');
    }
}
