<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\StepHandlers;

use App\Models\Server;
use App\Models\User;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\BackupKind;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Contracts\StepOutcome;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepParams;
use MinePilot\Server\Contracts\ServerGateway;

/**
 * Sends ONE Minecraft console command (params: command). The command is sent exactly as written;
 * nothing is stripped, a leading "/" is refused instead. Verification only confirms "sent": the
 * result shows up in the console and the logs.
 */
final class ConsoleCommandHandler implements StepHandler
{
    private const PARAMS = ['command'];

    /** Used when config('minepilot.plan_command_max_length') is missing. */
    private const DEFAULT_MAX_LENGTH = 1000;

    /** Vanilla and proxy commands that change who may join or who has rights. */
    private const PLAYER_COMMANDS = ['op', 'deop', 'whitelist', 'ban', 'ban-ip', 'pardon', 'pardon-ip', 'kick'];

    public function __construct(private readonly ServerGateway $gateway)
    {
    }

    public function type(): StepType
    {
        return StepType::ConsoleCommand;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        $words = preg_split('/\s+/', trim(StepParams::of($step)->string('command'))) ?: [''];
        // "minecraft:op" is the same command as "op".
        $name = strtolower((string) preg_replace('/^[a-z0-9_.-]+:/i', '', $words[0]));

        // SECURITY: player management needs its own permission on top of console access.
        return in_array($name, self::PLAYER_COMMANDS, true)
            ? [AiPermission::ConsoleCommand, AiPermission::PlayerManage]
            : [AiPermission::ConsoleCommand];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return [];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        $command = StepParams::of($step)->allowOnly(self::PARAMS)->string('command');

        if (str_starts_with($command, '/')) {
            throw new InvalidPlan('command_slash');
        }
        // SECURITY: a line break would smuggle a second command into a single approved step.
        if (preg_match('/[\x00-\x1F\x7F]/', $command) === 1) {
            throw new InvalidPlan('command_multiline');
        }
        if (strlen($command) > (int) config('minepilot.plan_command_max_length', self::DEFAULT_MAX_LENGTH)) {
            throw new InvalidPlan('param_too_long', ['param' => 'command']);
        }
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        return new StepPreview(__('minepilot::plans.steps.console_command.summary', [
            'command' => StepParams::of($step)->string('command'),
        ]));
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::None;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $command = StepParams::of($step)->string('command');
        $this->gateway->sendCommand($server, $command);

        return new StepOutcome(true, null, $command);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        return $outcome->success;
    }
}
