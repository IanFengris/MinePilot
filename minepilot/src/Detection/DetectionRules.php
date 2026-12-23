<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use Closure;
use MinePilot\Detection\Dto\EggFacts;
use MinePilot\Enums\ServerSoftware;

/**
 * Ordered table of detection rules (plan MC-10). The order matters: more specific software comes first
 * (Purpur before Paper before Spigot, NeoForge before Forge, Waterfall before BungeeCord).
 * Pure matching; never mutates a server and reads no file contents.
 */
final class DetectionRules
{
    public const SERVER_PROPERTIES = 'server.properties';

    public const VERSION_HISTORY = 'version_history.json';

    /** @var list<DetectionRule> */
    private readonly array $rules;

    public function __construct()
    {
        $this->rules = [
            new DetectionRule(ServerSoftware::Purpur, [['purpur.yml']], ['purpur']),
            new DetectionRule(ServerSoftware::Paper, [['config/paper-global.yml'], ['paper.yml']], ['paper', 'folia']),
            new DetectionRule(ServerSoftware::Spigot, [['spigot.yml']], ['spigot', 'craftbukkit']),
            new DetectionRule(ServerSoftware::NeoForge, [['libraries/net/neoforged']], ['neoforge']),
            new DetectionRule(ServerSoftware::Forge, [['libraries/net/minecraftforge']], ['forge']),
            new DetectionRule(ServerSoftware::Quilt, [['quilt-server-launch.jar']], ['quilt']),
            new DetectionRule(ServerSoftware::Fabric, [['fabric-server-launch.jar'], ['.fabric']], ['fabric']),
            new DetectionRule(ServerSoftware::Velocity, [['velocity.toml']], ['velocity']),
            new DetectionRule(ServerSoftware::Waterfall, [['waterfall.yml']], ['waterfall']),
            new DetectionRule(ServerSoftware::BungeeCord, [['config.yml', 'modules'], ['BungeeCord.jar']], ['bungeecord', 'bungee']),
            new DetectionRule(ServerSoftware::PocketMine, [['PocketMine-MP.phar']], ['pocketmine']),
            new DetectionRule(ServerSoftware::Bedrock, [['bedrock_server'], ['bedrock_server.exe']], ['bedrock']),
            new DetectionRule(ServerSoftware::Vanilla, [], ['vanilla']),
        ];
    }

    /** @return list<DetectionRule> */
    public function all(): array
    {
        return $this->rules;
    }

    /** Whether the egg itself (name, tags, images, startup) says Minecraft; files can be anything a user uploads. */
    public function isMinecraftEgg(EggFacts $facts): bool
    {
        // "Vanilla" alone says nothing: there are Terraria and Rust eggs with that name.
        return str_contains($facts->haystack(), 'minecraft') || ! in_array($this->byEgg($facts), [null, ServerSoftware::Vanilla], true);
    }

    /**
     * Finds the software. Order of evidence: files in the root, then egg metadata, then a lone
     * server.properties (= Vanilla). Returns Unknown when nothing matches.
     *
     * @param Closure(string): bool $exists true when the root-relative path exists on the server
     */
    public function match(EggFacts $facts, Closure $exists): ServerSoftware
    {
        return $this->byFiles($exists) ?? $this->byEgg($facts) ?? $this->byLoneProperties($exists) ?? ServerSoftware::Unknown;
    }

    private function byFiles(Closure $exists): ?ServerSoftware
    {
        foreach ($this->rules as $rule) {
            foreach ($rule->fileSets as $paths) {
                if ($this->allExist($paths, $exists)) {
                    return $rule->software;
                }
            }
        }

        return null;
    }

    /**
     * @param list<string> $paths
     * @param Closure(string): bool $exists
     */
    private function allExist(array $paths, Closure $exists): bool
    {
        foreach ($paths as $path) {
            if (! $exists($path)) {
                return false;
            }
        }

        return true;
    }

    private function byEgg(EggFacts $facts): ?ServerSoftware
    {
        $haystack = $facts->haystack();

        foreach ($this->rules as $rule) {
            foreach ($rule->eggKeywords as $word) {
                if (str_contains($haystack, $word)) {
                    return $rule->software;
                }
            }
        }

        return null;
    }

    private function byLoneProperties(Closure $exists): ?ServerSoftware
    {
        return $exists(self::SERVER_PROPERTIES) ? ServerSoftware::Vanilla : null;
    }
}
