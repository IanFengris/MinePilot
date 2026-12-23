<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Content;

use MinePilot\Exceptions\MinePilotException;

/** The AI named a content source that does not exist or is disabled, or no source is enabled at all. */
final class UnknownContentSource extends MinePilotException
{
    /** @param list<string> $enabledKeys */
    public function __construct(public readonly ?string $source, public readonly array $enabledKeys)
    {
        parent::__construct('Unknown content source');
    }

    public function userMessage(): string
    {
        if ($this->enabledKeys === []) {
            return __('minepilot::tools.errors.no_sources');
        }

        return __('minepilot::tools.errors.unknown_source', [
            'source' => (string) $this->source,
            'sources' => implode(', ', $this->enabledKeys),
        ]);
    }
}
