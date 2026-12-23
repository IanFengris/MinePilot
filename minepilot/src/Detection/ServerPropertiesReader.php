<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use MinePilot\Server\Contracts\ServerGateway;
use Throwable;

/**
 * Parses server.properties through the gateway (as the system).
 *
 * SECURITY: the file may contain secrets (rcon.password). allowList() is the only way values leave
 * the Detection layer, and only for callers who may read files.
 */
final class ServerPropertiesReader
{
    /** Keys that are safe and useful to show. Everything else, e.g. rcon.password, is dropped. */
    private const SAFE_KEYS = [
        'motd', 'server-name', 'level-name', 'gamemode', 'difficulty', 'max-players', 'online-mode',
        'server-port', 'view-distance', 'white-list', 'allow-list', 'pvp',
    ];

    /** Keys that may carry a version (best effort; vanilla servers normally have none). */
    private const VERSION_KEYS = ['minecraft-version', 'version'];

    public function __construct(private readonly ServerGateway $gateway)
    {
    }

    /** @return array<string, string> every key of the file; empty when unreadable */
    public function read(Server $server): array
    {
        try {
            $content = $this->gateway->readFile($server, DetectionRules::SERVER_PROPERTIES);
        } catch (Throwable) {
            return [];
        }

        $values = [];
        foreach (preg_split('/\r\n|\n|\r/', mb_scrub($content, 'UTF-8')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = trim($value);
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    public function allowList(array $values): array
    {
        return array_intersect_key($values, array_flip(self::SAFE_KEYS));
    }

    /** @param array<string, string> $values */
    public function version(array $values): ?string
    {
        foreach (self::VERSION_KEYS as $key) {
            if (isset($values[$key]) && preg_match('/^\d/', $values[$key]) === 1) {
                return $values[$key];
            }
        }

        return null;
    }
}
