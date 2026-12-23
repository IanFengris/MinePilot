<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use Carbon\CarbonImmutable;

/**
 * The user's permission for the AI to read certain paths in this conversation.
 * A grant on a folder covers everything inside it. Holds data only.
 */
final readonly class ReadGrant
{
    /** @param list<string> $paths */
    public function __construct(public array $paths, public CarbonImmutable $grantedAt)
    {
    }

    public function covers(string $path): bool
    {
        $candidate = self::canonical($path);
        if ($candidate === null) {
            return false;
        }

        foreach ($this->paths as $granted) {
            $root = self::canonical($granted);
            if ($root === null) {
                continue;
            }
            if ($root === '' || $candidate === $root || str_starts_with($candidate, $root.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns "" for the root, "a/b" otherwise, or null if the path contains ".." or a NUL byte.
     * SECURITY: traversal never matches a grant, even if PathGuard was skipped by mistake.
     */
    private static function canonical(string $path): ?string
    {
        if (str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }

        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                return null;
            }
            $parts[] = $segment;
        }

        return implode('/', $parts);
    }

    /** @return array{paths: list<string>, granted_at: string} */
    public function toArray(): array
    {
        return ['paths' => $this->paths, 'granted_at' => $this->grantedAt->toIso8601String()];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            array_values(array_map('strval', (array) ($data['paths'] ?? []))),
            CarbonImmutable::parse((string) $data['granted_at']),
        );
    }
}
