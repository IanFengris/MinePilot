<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** A clickable web source used in an answer. */
final readonly class Citation
{
    public function __construct(public string $title, public string $url)
    {
    }

    /** @return array{title: string, url: string} */
    public function toArray(): array
    {
        return ['title' => $this->title, 'url' => $this->url];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) ($data['title'] ?? ''), (string) ($data['url'] ?? ''));
    }
}
