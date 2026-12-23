<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolRegistry;
use MinePilot\Tools\ToolResult;

/**
 * Runs a tool the model asked for, but only if the registry knows it AND it is available to the caller's
 * mode and role. Otherwise returns the error "Tool not available" (security rule 11: a subagent calling
 * propose_plan gets exactly this). Used by the orchestrator for every agent role.
 */
final class ToolGate
{
    public function __construct(private readonly ToolRegistry $tools)
    {
    }

    /** @param array<string, mixed> $arguments */
    public function run(ToolContext $context, string $name, array $arguments): ToolResult
    {
        $tool = $this->tools->find($name);
        if ($tool === null || ! $tool->isAvailable($context->state->mode, $context->role)) {
            return new ToolResult(__('minepilot::agents.errors.tool_not_available'), true);
        }

        return $tool->run($context, $arguments);
    }
}
