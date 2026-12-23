<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Enums\AgentRole;
use MinePilot\Support\PromptLibrary;

/**
 * The short instruction block appended to the MAIN agent's prompt (flow 8.7 step 1): use spawn_subagents
 * when a request covers more than one area. Subagents and the reviewer get nothing. Decides nothing itself.
 */
final class DelegationPolicy
{
    private const PROMPT = 'delegation';

    public function __construct(private readonly PromptLibrary $prompts)
    {
    }

    /** Text to append to the system prompt, or '' when this role may not delegate. */
    public function instruction(AgentRole $role): string
    {
        return $role === AgentRole::Main ? trim($this->prompts->get(self::PROMPT)) : '';
    }
}
