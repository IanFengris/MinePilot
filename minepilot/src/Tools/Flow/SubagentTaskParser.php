<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Flow;

/**
 * Cleans the raw "tasks" argument of spawn_subagents: keeps only well-formed tasks, trims and cuts the
 * texts to the configured length. Pure function of its input; invalid entries are dropped, not repaired.
 */
final class SubagentTaskParser
{
    private function __construct()
    {
    }

    /** @return list<array{role_label: string, instructions: string, paths_hint: list<string>}> */
    public static function parse(mixed $raw): array
    {
        $limit = (int) config('minepilot.subagent_text_max_chars');
        $maxPaths = (int) config('minepilot.tool_read_request_max_paths');
        $specs = [];

        foreach (is_array($raw) ? $raw : [] as $task) {
            $instructions = is_array($task) && is_string($task['instructions'] ?? null) ? trim($task['instructions']) : '';
            if ($instructions === '') {
                continue;
            }
            $label = is_string($task['role_label'] ?? null) ? trim($task['role_label']) : '';
            $hints = array_filter((array) ($task['paths_hint'] ?? []), static fn (mixed $p): bool => is_string($p) && trim($p) !== '');

            $specs[] = [
                'role_label' => mb_substr($label !== '' ? $label : __('minepilot::agents.tool.default_label', ['n' => count($specs) + 1]), 0, $limit),
                'instructions' => mb_substr($instructions, 0, $limit),
                'paths_hint' => array_map(
                    static fn (string $p): string => mb_substr(trim($p), 0, $limit),
                    array_slice(array_values($hints), 0, $maxPaths),
                ),
            ];
        }

        return $specs;
    }
}
