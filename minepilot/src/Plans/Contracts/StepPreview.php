<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Contracts;

/** What the plan card shows for one step: a summary, an optional diff and the base hash. */
final readonly class StepPreview
{
    public function __construct(
        public string $summary,
        public ?string $diff = null,
        public ?string $baseSha256 = null,
    ) {
    }

    /** @return array{summary: string, diff: ?string, base_sha256: ?string} */
    public function toArray(): array
    {
        return ['summary' => $this->summary, 'diff' => $this->diff, 'base_sha256' => $this->baseSha256];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['summary'] ?? ''),
            isset($data['diff']) ? (string) $data['diff'] : null,
            isset($data['base_sha256']) ? (string) $data['base_sha256'] : null,
        );
    }
}
