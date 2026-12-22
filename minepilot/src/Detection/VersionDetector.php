<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use MinePilot\Server\Contracts\ServerGateway;
use Throwable;

/** Finds the Minecraft version in version_history.json (Paper family). Reads as the system. */
final class VersionDetector
{
    /** Paper writes e.g. {"currentVersion":"1.21.4-123-abcdef (MC: 1.21.4)"}. */
    private const PAPER_VERSION_PATTERN = '/\(MC:\s*([0-9][0-9A-Za-z.\-]*)\)/';

    public function __construct(private readonly ServerGateway $gateway)
    {
    }

    public function fromVersionHistory(Server $server): ?string
    {
        try {
            $json = $this->gateway->readFile($server, '/'.DetectionRules::VERSION_HISTORY);
        } catch (Throwable) {
            return null;
        }

        $data = json_decode($json, true);
        $current = is_array($data) ? ($data['currentVersion'] ?? null) : null;

        return is_string($current) && preg_match(self::PAPER_VERSION_PATTERN, $current, $m) === 1 ? $m[1] : null;
    }
}
