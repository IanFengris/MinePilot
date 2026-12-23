<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use App\Models\Server;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\FileEntry;
use MinePilot\Tools\InvalidToolArguments;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;

/**
 * search_files: finds names containing a text below a folder (limited depth, result count and folder count,
 * all from config). Looks at names only, never at file content. Needs a read grant for the start folder,
 * which then covers everything below it. Never writes.
 */
final class SearchFilesTool extends ReadOnlyTool
{
    public const NAME = 'search_files';

    public function __construct(
        ToolSupport $support,
        private readonly ServerGateway $gateway,
        private readonly ReadAuthorizer $reads,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.search_files.description', [
            'depth' => (int) config('minepilot.tool_search_max_depth'),
            'max' => (int) config('minepilot.tool_search_max_results'),
        ]);
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => ['type' => 'string', 'description' => __('minepilot::tools.search_files.path')],
                'name_contains' => ['type' => 'string', 'description' => __('minepilot::tools.search_files.name_contains')],
            ],
            'required' => ['path', 'name_contains'],
        ];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $path = $this->reads->authorize($context, $this->requiredString($arguments, 'path'));
        $needle = trim($this->requiredString($arguments, 'name_contains'));
        if ($needle === '') {
            throw InvalidToolArguments::invalid('name_contains');
        }

        [$matches, $notes] = $this->search($context->server, $path, $needle);
        $shown = $path === '' ? '/' : $path;
        $vars = ['path' => $shown, 'needle' => $needle];

        if ($matches === []) {
            return $this->support->result(implode("\n", [__('minepilot::tools.search_files.none', $vars), ...$notes]));
        }

        return $this->support->result(implode("\n", [__('minepilot::tools.search_files.header', $vars), ...$matches, ...$notes]));
    }

    /**
     * Breadth-first walk, so shallow matches come first.
     *
     * @return array{0: list<string>, 1: list<string>} matching paths and notes about hit limits
     */
    private function search(Server $server, string $start, string $needle): array
    {
        $maxDepth = (int) config('minepilot.tool_search_max_depth');
        $maxResults = (int) config('minepilot.tool_search_max_results');
        $maxDirs = (int) config('minepilot.tool_search_max_directories');

        $matches = [];
        $queue = [[$start, 1]];
        $listed = 0;

        while ($queue !== []) {
            [$folder, $depth] = array_shift($queue);
            if ($listed >= $maxDirs) {
                return [$matches, [__('minepilot::tools.search_files.dirs_limit_reached', ['max' => $maxDirs])]];
            }
            $listed++;

            foreach ($this->gateway->listDirectory($server, $folder) as $entry) {
                if (! $this->reads->isVisible($entry->path)) {
                    continue;
                }
                if ($this->matches($entry, $needle)) {
                    $matches[] = $entry->path.($entry->isDir ? '/' : '');
                }
                if ($entry->isDir && $depth < $maxDepth) {
                    $queue[] = [$entry->path, $depth + 1];
                }
                if (count($matches) >= $maxResults) {
                    return [$matches, [__('minepilot::tools.search_files.limit_reached', ['max' => $maxResults])]];
                }
            }
        }

        return [$matches, []];
    }

    private function matches(FileEntry $entry, string $needle): bool
    {
        return mb_stripos($entry->name, $needle) !== false;
    }
}
