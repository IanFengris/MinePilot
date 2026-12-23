<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Detection\Dto\InstalledContent;

/** Turns the installed-content list into text for the AI. Pure formatting, no I/O. */
final class InstalledContentFormatter
{
    /** @param list<InstalledContent> $content */
    public function format(array $content): string
    {
        if ($content === []) {
            return __('minepilot::tools.list_installed_content.none');
        }

        return implode("\n", array_map(
            static fn (InstalledContent $item): string => __('minepilot::tools.content.entry', [
                'label' => $item->version === null
                    ? $item->name
                    : __('minepilot::tools.content.with_version', ['name' => $item->name, 'version' => $item->version]),
                'file' => $item->file,
                'kind' => $item->kind->label(),
                'data' => $item->hasDataFolder ? __('minepilot::tools.content.data_folder') : '',
            ]),
            $content,
        ));
    }
}
