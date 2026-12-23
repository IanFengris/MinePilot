<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Detection\Dto\InstalledContent;
use MinePilot\Detection\InstalledContentScanner;
use MinePilot\Detection\MinecraftDetector;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\ServerResources;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;

/**
 * get_server_summary: name, software, version, limits, state, resources and installed content. Needs no read
 * grant. Anything derived from private files (version from files, installed content) is only included when
 * the user may read files (callerMayReadFiles). Never writes.
 */
final class GetServerSummaryTool extends ReadOnlyTool
{
    public const NAME = 'get_server_summary';

    public function __construct(
        ToolSupport $support,
        private readonly ServerGateway $gateway,
        private readonly MinecraftDetector $detector,
        private readonly InstalledContentScanner $scanner,
        private readonly ReadAuthorizer $reads,
        private readonly ServerSummaryFormatter $summary,
        private readonly InstalledContentFormatter $content,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.get_server_summary.description');
    }

    public function jsonSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $mayRead = $this->reads->mayReadFiles($context);
        $detected = $this->detector->detect($context->server, $mayRead);
        $lines = $this->summary->lines($context->server, $detected, $this->resources($context));

        if ($mayRead) {
            $lines[] = __('minepilot::tools.summary.installed');
            $lines[] = $this->installed($context, $detected->software);
        }

        return $this->support->result(implode("\n", $lines));
    }

    /** A stopped or unreachable node must not break the summary. */
    private function installed(ToolContext $context, ServerSoftware $software): string
    {
        try {
            $found = $this->scanner->scan($context->server, true, $software);
        } catch (MinePilotException $e) {
            return $e->userMessage();
        }

        return $this->content->format(array_values(array_filter(
            $found,
            fn (InstalledContent $item): bool => $this->reads->isVisible($context, $item->file),
        )));
    }

    private function resources(ToolContext $context): ?ServerResources
    {
        try {
            return $this->gateway->resources($context->server);
        } catch (MinePilotException) {
            return null;
        }
    }
}
