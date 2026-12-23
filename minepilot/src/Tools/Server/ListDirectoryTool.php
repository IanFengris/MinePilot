<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\FileEntry;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;

/**
 * list_directory: lists one folder after the read-grant check. Hides denied entries. Never writes.
 */
final class ListDirectoryTool extends ReadOnlyTool
{
    public const NAME = 'list_directory';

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
        return __('minepilot::tools.list_directory.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => ['type' => 'string', 'description' => __('minepilot::tools.list_directory.path')],
            ],
            'required' => ['path'],
        ];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $path = $this->reads->authorize($context, $this->requiredString($arguments, 'path'));
        $entries = array_filter(
            $this->gateway->listDirectory($context->server, $path),
            fn (FileEntry $entry): bool => $this->reads->isVisible($context, $entry->path),
        );

        $shown = $path === '' ? '/' : $path;
        if ($entries === []) {
            return $this->support->result(__('minepilot::tools.list_directory.empty', ['path' => $shown]));
        }

        $lines = array_map(
            static fn (FileEntry $entry): string => $entry->isDir
                ? __('minepilot::tools.list_directory.dir', ['name' => $entry->name])
                : __('minepilot::tools.list_directory.file', ['name' => $entry->name, 'size' => $entry->size]),
            $entries,
        );

        return $this->support->result(
            __('minepilot::tools.list_directory.header', ['path' => $shown])."\n".implode("\n", $lines),
        );
    }
}
