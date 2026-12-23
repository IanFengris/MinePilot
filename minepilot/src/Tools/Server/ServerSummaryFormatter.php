<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use App\Models\Server;
use MinePilot\Detection\Dto\DetectedServer;
use MinePilot\Server\Dto\ServerResources;

/** Builds the text of get_server_summary from already gathered facts. Pure formatting, no I/O. */
final class ServerSummaryFormatter
{
    private const BYTES_PER_MB = 1048576;

    /** @return list<string> */
    public function lines(Server $server, DetectedServer $detected, ?ServerResources $resources): array
    {
        return [
            __('minepilot::tools.summary.name', ['value' => (string) $server->name]),
            __('minepilot::tools.summary.software', ['value' => $detected->software->label()]),
            __('minepilot::tools.summary.edition', ['value' => $detected->edition->label()]),
            __('minepilot::tools.summary.version', ['value' => $detected->mcVersion ?? __('minepilot::tools.summary.unknown')]),
            __('minepilot::tools.summary.limits', [
                'memory' => $this->limit((int) $server->memory, 'megabytes'),
                'disk' => $this->limit((int) $server->disk, 'megabytes'),
                'cpu' => $this->limit((int) $server->cpu, 'percent'),
            ]),
            ...$this->resourceLines($resources),
        ];
    }

    /** @return list<string> */
    private function resourceLines(?ServerResources $resources): array
    {
        if ($resources === null) {
            return [__('minepilot::tools.summary.resources_unavailable')];
        }

        return [
            __('minepilot::tools.summary.status', ['value' => $resources->state]),
            __('minepilot::tools.summary.resources', [
                'cpu' => round($resources->cpuPercent, 1),
                'memory' => intdiv($resources->memoryBytes, self::BYTES_PER_MB),
                'disk' => intdiv($resources->diskBytes, self::BYTES_PER_MB),
                'uptime' => $resources->uptimeSeconds,
            ]),
        ];
    }

    /** A limit of 0 means unlimited in Pelican. */
    private function limit(int $value, string $unitKey): string
    {
        return $value === 0
            ? __('minepilot::tools.summary.unlimited')
            : __('minepilot::tools.summary.'.$unitKey, ['value' => $value]);
    }
}
