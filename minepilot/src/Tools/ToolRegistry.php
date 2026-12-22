<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools;

use Illuminate\Contracts\Container\Container;
use MinePilot\Ai\Dto\ToolDefinition;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Tools\Content\GetContentVersionsTool;
use MinePilot\Tools\Content\SearchContentTool;
use MinePilot\Tools\Contracts\Tool;
use MinePilot\Tools\Server\GetServerSummaryTool;
use MinePilot\Tools\Server\ListDirectoryTool;
use MinePilot\Tools\Server\ListInstalledContentTool;
use MinePilot\Tools\Server\ReadConsoleTool;
use MinePilot\Tools\Server\ReadFileTool;
use MinePilot\Tools\Server\RequestReadAccessTool;
use MinePilot\Tools\Server\SearchFilesTool;

/**
 * The list of tools the AI may call and what each role and mode may see (plan 2.8: add a tool by adding its
 * class to TOOLS). Never runs a tool; the orchestrator does, after checking isAvailable().
 */
final class ToolRegistry
{
    /** @var list<class-string<Tool>> */
    public const TOOLS = [
        GetServerSummaryTool::class,
        RequestReadAccessTool::class,
        ReadFileTool::class,
        ListDirectoryTool::class,
        SearchFilesTool::class,
        ReadConsoleTool::class,
        ListInstalledContentTool::class,
        SearchContentTool::class,
        GetContentVersionsTool::class,
    ];

    /**
     * Tools owned by other tickets (web research MC-22, plans MC-08, flow MC-12, subagents MC-13). They are
     * added only when their class exists, so this ticket works before they are merged. Their owners move
     * the class into TOOLS when they finish.
     *
     * @var list<string>
     */
    public const OPTIONAL_TOOLS = [
        'MinePilot\\Tools\\Web\\WebSearchTool',
        'MinePilot\\Tools\\Web\\FetchPageTool',
        'MinePilot\\Tools\\Flow\\ProposePlanTool',
        'MinePilot\\Tools\\Flow\\RequestModeSwitchTool',
        'MinePilot\\Tools\\Flow\\SpawnSubagentsTool',
    ];

    /** @var array<string, Tool>|null tools by name, built on first use */
    private ?array $tools = null;

    /** @param list<class-string<Tool>>|null $classes replaces TOOLS and OPTIONAL_TOOLS (tests) */
    public function __construct(
        private readonly Container $container,
        private readonly ?array $classes = null,
    ) {
    }

    /** @return list<Tool> */
    public function all(): array
    {
        return array_values($this->tools());
    }

    public function find(string $name): ?Tool
    {
        return $this->tools()[$name] ?? null;
    }

    /**
     * What the model is told about the tools this agent may call right now.
     *
     * @return list<ToolDefinition>
     */
    public function definitionsFor(ChatMode $mode, AgentRole $role): array
    {
        $definitions = [];
        foreach ($this->tools() as $tool) {
            if ($tool->isAvailable($mode, $role)) {
                $definitions[] = new ToolDefinition($tool->name(), $tool->description(), $tool->jsonSchema());
            }
        }

        return $definitions;
    }

    /** @return array<string, Tool> */
    private function tools(): array
    {
        if ($this->tools === null) {
            $this->tools = [];
            foreach ($this->classes ?? [...self::TOOLS, ...array_filter(self::OPTIONAL_TOOLS, class_exists(...))] as $class) {
                $tool = $this->container->make($class);
                $this->tools[$tool->name()] = $tool;
            }
        }

        return $this->tools;
    }
}
