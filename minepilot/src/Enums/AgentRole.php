<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Which kind of agent is running. Subagents and reviewers are read-only. */
enum AgentRole: string
{
    case Main = 'main';
    case Subagent = 'subagent';
    case Reviewer = 'reviewer';

    public function label(): string
    {
        return __('minepilot::enums.agent_role.'.$this->value);
    }
}
