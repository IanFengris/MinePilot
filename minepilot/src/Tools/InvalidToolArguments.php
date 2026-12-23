<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools;

use MinePilot\Exceptions\MinePilotException;

/** The AI passed a tool argument that is missing or has the wrong type. The message goes back to the AI. */
final class InvalidToolArguments extends MinePilotException
{
    private function __construct(private readonly string $text)
    {
        parent::__construct('Invalid tool arguments');
    }

    public static function missing(string $name): self
    {
        return new self(__('minepilot::tools.errors.missing_argument', ['name' => $name]));
    }

    public static function invalid(string $name): self
    {
        return new self(__('minepilot::tools.errors.invalid_argument', ['name' => $name]));
    }

    public function userMessage(): string
    {
        return $this->text;
    }
}
