<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Flow;

use MinePilot\Agents\SubagentMarkers;
use MinePilot\Agents\SubagentRunner;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Tools\Contracts\Tool;
use MinePilot\Tools\ToolActivity;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;

/**
 * spawn_subagents: the main agent hands independent investigations to read-only subagents (flow 8.7).
 * Main role only, so depth is fixed at 1. It returns a placeholder at once; the real reports replace it
 * when all subagents are done. Never gives a subagent write access or a read grant.
 */
final class SpawnSubagentsTool implements Tool
{
    public const NAME = 'spawn_subagents';

    public function __construct(
        private readonly SubagentRunner $runner,
        private readonly ToolActivity $activity,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::agents.tool.description');
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['tasks' => [
                'type' => 'array',
                'description' => __('minepilot::agents.tool.tasks'),
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'role_label' => ['type' => 'string', 'description' => __('minepilot::agents.tool.role_label')],
                        'instructions' => ['type' => 'string', 'description' => __('minepilot::agents.tool.instructions')],
                        'paths_hint' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => __('minepilot::agents.tool.paths_hint'),
                        ],
                    ],
                    'required' => ['role_label', 'instructions'],
                ],
            ]],
            'required' => ['tasks'],
        ];
    }

    /** SECURITY: main role only. Subagents never get this tool, so they cannot spawn more (depth 1). */
    public function isAvailable(ChatMode $mode, AgentRole $role): bool
    {
        return $role === AgentRole::Main;
    }

    /** @param array<string, mixed> $arguments */
    public function run(ToolContext $context, array $arguments): ToolResult
    {
        return $this->activity->track($context, self::NAME, $arguments, fn (): ToolResult => $this->spawn($context, $arguments));
    }

    /** @param array<string, mixed> $arguments */
    private function spawn(ToolContext $context, array $arguments): ToolResult
    {
        if ($context->role !== AgentRole::Main) {
            return $this->error(__('minepilot::agents.errors.tool_not_available'));
        }
        if ($this->runner->isWaiting($context->state)) {
            return $this->error(__('minepilot::agents.errors.already_running'));
        }

        $specs = SubagentTaskParser::parse($arguments['tasks'] ?? null);
        $max = (int) config('minepilot.subagent_max_per_call');
        if ($specs === []) {
            return $this->error(__('minepilot::agents.errors.no_tasks'));
        }
        if (count($specs) > $max) {
            return $this->error(__('minepilot::agents.errors.too_many', ['max' => $max]));
        }

        $launch = $this->runner->start($context->state, $specs);

        // The jobs are queued by ToolRunner after this result and the running events are saved (R-3 B1/S1).
        return new ToolResult(
            __('minepilot::agents.tool.started', [
                'count' => count($launch->agentIds),
                'ids' => implode(', ', $launch->agentIds),
                'marker' => SubagentMarkers::running($launch->token),
            ]),
            afterSave: fn () => $this->runner->dispatch($launch),
        );
    }

    private function error(string $message): ToolResult
    {
        return new ToolResult($message, true);
    }
}
