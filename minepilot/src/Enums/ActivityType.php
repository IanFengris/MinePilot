<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Kind of entry in the activity timeline. */
enum ActivityType: string
{
    case AiCall = 'ai_call';
    case ToolCall = 'tool_call';
    case PlanStep = 'plan_step';
    case Review = 'review';
    case Subagent = 'subagent';
    case Compaction = 'compaction';
    case Backup = 'backup';
    case Stopped = 'stopped';
    case Error = 'error';

    public function label(): string
    {
        return __('minepilot::enums.activity_type.'.$this->value);
    }
}
