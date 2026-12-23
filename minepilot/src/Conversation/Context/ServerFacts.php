<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Context;

use App\Models\Server;
use MinePilot\Detection\Dto\DetectedServer;

/**
 * The short "this server" block of the system prompt: name, software, edition, version. Live resources and
 * installed content are NOT included; the AI fetches them with get_server_summary when it needs them.
 * Reads nothing from the server itself.
 */
final class ServerFacts
{
    public function build(Server $server, DetectedServer $detected): string
    {
        $lines = [
            __('minepilot::chat.context.server_header'),
            __('minepilot::tools.summary.name', ['value' => (string) $server->name]),
            __('minepilot::tools.summary.software', ['value' => $detected->software->label()]),
            __('minepilot::tools.summary.edition', ['value' => $detected->edition->label()]),
            __('minepilot::tools.summary.version', ['value' => $detected->mcVersion ?? __('minepilot::tools.summary.unknown')]),
        ];

        return implode("\n", $lines);
    }
}
