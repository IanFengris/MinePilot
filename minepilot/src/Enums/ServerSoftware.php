<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Minecraft server software the detector can recognise. */
enum ServerSoftware: string
{
    case Paper = 'paper';
    case Spigot = 'spigot';
    case Purpur = 'purpur';
    case Vanilla = 'vanilla';
    case Fabric = 'fabric';
    case Forge = 'forge';
    case NeoForge = 'neoforge';
    case Quilt = 'quilt';
    case Velocity = 'velocity';
    case BungeeCord = 'bungeecord';
    case Waterfall = 'waterfall';
    case Bedrock = 'bedrock';
    case PocketMine = 'pocketmine';
    case Unknown = 'unknown';

    public function label(): string
    {
        return __('minepilot::enums.server_software.'.$this->value);
    }

    public function edition(): Edition
    {
        return match ($this) {
            self::Velocity, self::BungeeCord, self::Waterfall => Edition::Proxy,
            self::Bedrock, self::PocketMine => Edition::Bedrock,
            default => Edition::Java,
        };
    }

    /** Name of the file in resources/prompts/software/ (without extension). */
    public function promptName(): string
    {
        return match ($this) {
            self::Waterfall => self::BungeeCord->value,
            default => $this->value,
        };
    }

    public function isSupported(): bool
    {
        return $this !== self::Unknown;
    }
}
