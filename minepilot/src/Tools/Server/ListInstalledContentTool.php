<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Detection\Dto\InstalledContent;
use MinePilot\Detection\InstalledContentScanner;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;

/**
 * list_installed_content: plugins, mods or packs by file name via InstalledContentScanner. Needs no read grant
 * (file names only) but the user must hold file_read, which is passed on as callerMayReadFiles. Never writes.
 */
final class ListInstalledContentTool extends ReadOnlyTool
{
    public const NAME = 'list_installed_content';

    public function __construct(
        ToolSupport $support,
        private readonly InstalledContentScanner $scanner,
        private readonly ReadAuthorizer $reads,
        private readonly InstalledContentFormatter $formatter,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.list_installed_content.description');
    }

    public function jsonSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        if (! $this->reads->mayReadFiles($context)) {
            return $this->support->error(__('minepilot::tools.list_installed_content.no_access'));
        }

        $installed = array_values(array_filter(
            $this->scanner->scan($context->server, true),
            fn (InstalledContent $item): bool => $this->reads->isVisible($context, $item->file),
        ));

        return $this->support->result($this->formatter->format($installed));
    }
}
