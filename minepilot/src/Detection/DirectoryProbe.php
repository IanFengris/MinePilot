<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Server\Contracts\ServerGateway;
use Throwable;

/**
 * Answers "does this root-relative path exist?" for one detection run. Lists every folder at most
 * once (Wings has no stat call), so about 25 probes cost only a handful of daemon requests.
 * A folder that cannot be listed counts as empty; failures are counted so the caller logs once.
 */
final class DirectoryProbe
{
    /** @var array<string, array<string, true>> folder => names inside it */
    private array $listings = [];

    private int $failures = 0;

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly Server $server,
    ) {
    }

    public function exists(string $path): bool
    {
        $pos = strrpos($path, '/');
        $dir = $pos === false ? '' : substr($path, 0, $pos);
        $name = $pos === false ? $path : substr($path, $pos + 1);

        return isset($this->names($dir)[$name]);
    }

    /** Number of folders that could not be listed during this run. */
    public function failures(): int
    {
        return $this->failures;
    }

    /** @return array<string, true> */
    private function names(string $dir): array
    {
        if (! isset($this->listings[$dir])) {
            $this->listings[$dir] = $this->load($dir);
        }

        return $this->listings[$dir];
    }

    /** @return array<string, true> */
    private function load(string $dir): array
    {
        try {
            $names = [];
            foreach ($this->gateway->listDirectory($this->server, $dir) as $entry) {
                $names[$entry->name] = true;
            }

            return $names;
        } catch (Throwable $e) {
            // A folder that does not exist is an answer, not a failure.
            $this->failures += $e instanceof GatewayFailure && $e->reason === 'not_found' ? 0 : 1;

            return [];
        }
    }
}
