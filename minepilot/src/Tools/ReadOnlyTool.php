<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools;

use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Tools\Contracts\Tool;

/**
 * Base of every read-only tool: available in Ask and Agent mode to the main agent and to subagents,
 * wraps each call in activity tracking and turns domain errors into an error result for the AI.
 * Subclasses must never call a mutating ServerGateway method.
 */
abstract class ReadOnlyTool implements Tool
{
    public function __construct(protected readonly ToolSupport $support)
    {
    }

    public function isAvailable(ChatMode $mode, AgentRole $role): bool
    {
        return in_array($role, $this->allowedRoles(), true);
    }

    final public function run(ToolContext $context, array $arguments): ToolResult
    {
        return $this->support->activity->track($context, $this->name(), $arguments, function () use ($context, $arguments): ToolResult {
            try {
                return $this->execute($context, $arguments);
            } catch (MinePilotException $error) {
                return $this->support->error($error->userMessage());
            }
        });
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @throws MinePilotException turned into an error result by run()
     */
    abstract protected function execute(ToolContext $context, array $arguments): ToolResult;

    /** @return list<AgentRole> */
    protected function allowedRoles(): array
    {
        return [AgentRole::Main, AgentRole::Subagent];
    }

    /** @param array<string, mixed> $arguments */
    protected function requiredString(array $arguments, string $name): string
    {
        if (! array_key_exists($name, $arguments)) {
            throw InvalidToolArguments::missing($name);
        }
        if (! is_string($arguments[$name])) {
            throw InvalidToolArguments::invalid($name);
        }

        return $arguments[$name];
    }

    /** @param array<string, mixed> $arguments */
    protected function optionalInt(array $arguments, string $name): ?int
    {
        $value = $arguments[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if (is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) {
            return (int) $value;
        }

        throw InvalidToolArguments::invalid($name);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    protected function requiredStringList(array $arguments, string $name): array
    {
        if (! array_key_exists($name, $arguments)) {
            throw InvalidToolArguments::missing($name);
        }
        $list = $arguments[$name];
        if (! is_array($list) || $list === [] || array_filter($list, 'is_string') !== $list) {
            throw InvalidToolArguments::invalid($name);
        }

        return array_values($list);
    }
}
