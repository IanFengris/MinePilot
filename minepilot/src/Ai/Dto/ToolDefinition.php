<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** A tool the model may call, described with a JSON schema. */
final readonly class ToolDefinition
{
    /** @param array<string, mixed> $jsonSchema JSON-schema "object" for the arguments */
    public function __construct(public string $name, public string $description, public array $jsonSchema)
    {
    }
}
