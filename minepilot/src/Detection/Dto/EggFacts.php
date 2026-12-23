<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection\Dto;

/**
 * Egg and startup metadata of one server, used to recognise the software without any file access.
 * Holds public panel metadata only; never file contents.
 */
final readonly class EggFacts
{
    /**
     * @param list<string> $tags
     * @param list<string> $images
     */
    public function __construct(
        public ?int $eggId,
        public string $name,
        public array $tags,
        public array $images,
        public string $startup,
    ) {
    }

    /** Lower-case text of everything the egg keyword rules search in. */
    public function haystack(): string
    {
        return mb_strtolower(implode("\n", [$this->name, ...$this->tags, ...$this->images, $this->startup]));
    }
}
