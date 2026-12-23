<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Loads Markdown prompts from resources/prompts and keeps them in memory.
 * Never builds prompts from user input.
 */
final class PromptLibrary
{
    /** @var array<string, string> */
    private array $loaded = [];

    private readonly string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = rtrim($directory ?? dirname(__DIR__, 2).'/resources/prompts', '/\\');
    }

    /** @param string $name e.g. "main" or "software/paper" (no extension) */
    public function get(string $name): string
    {
        // SECURITY: only lowercase names with optional sub-folders; blocks "..", absolute paths and extensions.
        if (preg_match('#^[a-z0-9_]+(/[a-z0-9_]+)*$#', $name) !== 1) {
            throw new InvalidArgumentException('Invalid prompt name.');
        }

        return $this->loaded[$name] ??= $this->read($name);
    }

    private function read(string $name): string
    {
        $path = $this->directory.'/'.$name.'.md';
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new RuntimeException('Prompt file not found: '.$name);
        }

        return $content;
    }
}
