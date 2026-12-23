<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use MinePilot\Enums\PowerAction;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\ServerResources;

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

    /** Seen only when the old process ends; "missing" is not one of them, it also means the node did not answer. */
    private const STATES_DOWN = ['stopping', self::STATE_OFFLINE, 'starting'];

    /** Used when the matching config key is missing. */
    private const DEFAULT_TIMEOUT_SECONDS = 180;
    private const DEFAULT_INTERVAL_SECONDS = 1;

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly Sleeper $sleeper,
    ) {
    }

    /** True when the server reached the state the action leads to before the timeout. $before: its state before a restart. */
    public function reaches(Server $server, PowerAction $action, ?ServerResources $before = null): bool
    {
        $interval = max(1, (int) config('minepilot.power_poll_interval_seconds', self::DEFAULT_INTERVAL_SECONDS));
        $timeout = (int) config('minepilot.power_verify_timeout_seconds', self::DEFAULT_TIMEOUT_SECONDS);
        $target = $action === PowerAction::Stop ? self::STATE_OFFLINE : self::STATE_RUNNING;
        // "running" right after a restart is the old process: wait until it went down or its uptime started over.
        $restarted = $action !== PowerAction::Restart || $before?->state === self::STATE_OFFLINE;
        $uptime = $before->uptimeSeconds ?? 0;

        for ($elapsed = 0; ; $elapsed += $interval) {
            $now = $this->gateway->resources($server);
            $restarted = $restarted || in_array($now->state, self::STATES_DOWN, true) || ($now->isRunning() && $now->uptimeSeconds < $uptime);
            if ($restarted && $now->state === $target) {
                return true;
            }
            if ($elapsed >= $timeout) {
                return false;
            }
            $uptime = $now->isRunning() ? $now->uptimeSeconds : $uptime;
            $this->sleeper->sleep($interval);
        }
    }
}
