<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Content;

use MinePilot\Sources\Contracts\ContentSource;
use MinePilot\Sources\SourceRegistry;

/**
 * Picks the content sources a tool call may use. Only enabled sources are ever returned, even when the AI
 * names a disabled one. Never calls a source. Not final on purpose: tests replace it, because
 * SourceRegistry is final and reads the database.
 */
class SourceSelector
{
    public function __construct(private readonly SourceRegistry $registry)
    {
    }

    /**
     * @return list<ContentSource> all enabled sources, or the one named by $key
     *
     * @throws UnknownContentSource
     */
    public function select(?string $key): array
    {
        $enabled = $this->registry->enabled();
        if ($key === null || $key === '') {
            return $enabled !== [] ? $enabled : throw new UnknownContentSource(null, []);
        }

        // SECURITY: look the key up among the enabled sources only, so an admin's switch-off always wins.
        foreach ($enabled as $source) {
            if ($source->key() === $key) {
                return [$source];
            }
        }

        throw new UnknownContentSource($key, array_map(static fn (ContentSource $s): string => $s->key(), $enabled));
    }
}
