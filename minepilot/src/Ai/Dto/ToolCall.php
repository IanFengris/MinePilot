<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** A tool invocation requested by the model. */
final readonly class ToolCall
{
    /** @param array<string, mixed> $arguments */
    public function __construct(public string $id, public string $name, public array $arguments)
    {
    }

    /** @return array{id: string, name: string, arguments: array<string, mixed>} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'arguments' => $this->arguments];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['id'], (string) $data['name'], (array) ($data['arguments'] ?? []));
    }
}
