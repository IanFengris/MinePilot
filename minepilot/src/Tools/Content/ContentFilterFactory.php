<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Content;

use MinePilot\Detection\ContentKind;
use MinePilot\Detection\MinecraftDetector;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\LoaderMap;
use MinePilot\Tools\Server\ReadAuthorizer;
use MinePilot\Tools\ToolContext;

/**
 * Builds the ContentFilter that fits one server (game version, loaders, plugin or mod) from detection.
 * The game version is only used when it may be read from private files. Never reads file content itself.
 */
final class ContentFilterFactory
{
    public function __construct(
        private readonly MinecraftDetector $detector,
        private readonly ReadAuthorizer $reads,
    ) {
    }

    public function forServer(ToolContext $context): ContentFilter
    {
        $detected = $this->detector->detect($context->server, $this->reads->mayReadFiles($context));

        return new ContentFilter(
            gameVersion: $detected->mcVersion,
            loaders: LoaderMap::accepted($detected->software),
            kind: $this->kind($detected->software),
        );
    }

    private function kind(ServerSoftware $software): ?string
    {
        return match ($software) {
            ServerSoftware::Fabric, ServerSoftware::Forge, ServerSoftware::NeoForge, ServerSoftware::Quilt => ContentKind::Mod->value,
            ServerSoftware::Bedrock, ServerSoftware::Vanilla, ServerSoftware::Unknown => null,
            default => ContentKind::Plugin->value,
        };
    }
}
