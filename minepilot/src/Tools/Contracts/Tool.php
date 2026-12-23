<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Contracts;

use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;

/** Frozen contract (plan section 7). A tool the AI may call. Tools never mutate the server. */
interface Tool
{
    /** snake_case, unique */
    public function name(): string;

    /** What the AI reads; keep it short and precise. */
    public function description(): string;

    /** @return array<string, mixed> JSON-schema "object" for the arguments */
    public function jsonSchema(): array;

    public function isAvailable(ChatMode $mode, AgentRole $role): bool;

    /**
     * Never mutates the server.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function run(ToolContext $context, array $arguments): ToolResult;
}
