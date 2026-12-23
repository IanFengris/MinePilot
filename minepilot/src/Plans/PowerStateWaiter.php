<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use MinePilot\Enums\PowerAction;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Polls the server's power state until it matches a power action, for at most
 * minepilot.power_verify_timeout_seconds. Time is counted in sleeps, so tests need no real waiting.
 * Never changes the server.
 */
final class PowerStateWaiter
{
    /** Container states reported by Wings. */
    private const STATE_RUNNING = 'running';
    private const STATE_OFFLINE = 'offline';

    /** Used when the matching config key is missing. */
    private const DEFAULT_TIMEOUT_SECONDS = 30;
    private const DEFAULT_INTERVAL_SECONDS = 1;
    private const DEFAULT_RESTART_GRACE_SECONDS = 5;

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly Sleeper $sleeper,
    ) {
    }

    /** True when the server reached the state the action leads to before the timeout. */
    public function reaches(Server $server, PowerAction $action): bool
    {
        $interval = max(1, (int) config('minepilot.power_poll_interval_seconds', self::DEFAULT_INTERVAL_SECONDS));
        $timeout = (int) config('minepilot.power_verify_timeout_seconds', self::DEFAULT_TIMEOUT_SECONDS);
        $elapsed = 0;

        if ($action === PowerAction::Restart) {
            // A restart first leaves "running"; without this wait the old state would count as success.
            $grace = (int) config('minepilot.power_restart_grace_seconds', self::DEFAULT_RESTART_GRACE_SECONDS);
            while ($elapsed < $grace && $this->state($server) === self::STATE_RUNNING) {
                $this->sleeper->sleep($interval);
                $elapsed += $interval;
            }
        }

        $target = $action === PowerAction::Stop ? self::STATE_OFFLINE : self::STATE_RUNNING;
        while ($this->state($server) !== $target) {
            if ($elapsed >= $timeout) {
                return false;
            }
            $this->sleeper->sleep($interval);
            $elapsed += $interval;
        }

        return true;
    }

    private function state(Server $server): string
    {
        return $this->gateway->resources($server)->state;
    }
}
