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
use MinePilot\Enums\PowerAction;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Contracts\StepOutcome;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\PowerStateWaiter;
use MinePilot\Plans\StepParams;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\ServerResources;
use Throwable;

/**
 * Starts, stops or restarts the server (params: action). Verification polls the power state; if the
 * state is not reached in time the step is reported as "unclear" (verification pending), not failed.
 * The native permission of the single action is checked by StepAccessChecker.
 */
final class PowerHandler implements StepHandler
{
    private const PARAMS = ['action'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly PowerStateWaiter $waiter,
    ) {
    }

    public function type(): StepType
    {
        return StepType::Power;
    }

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array
    {
        return [AiPermission::Power];
    }

    /** @return list<string> */
    public function paths(PlanStep $step): array
    {
        return [];
    }

    public function validate(PlanStep $step, Server $server): void
    {
        StepParams::of($step)->allowOnly(self::PARAMS);
        $this->action($step);
    }

    public function preview(PlanStep $step, Server $server): StepPreview
    {
        return new StepPreview(__('minepilot::plans.steps.power.summary', ['action' => $this->action($step)->label()]));
    }

    public function backupKind(PlanStep $step): BackupKind
    {
        return BackupKind::None;
    }

    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome
    {
        $action = $this->action($step);
        $before = $action === PowerAction::Restart ? $this->stateBefore($server) : null;
        $this->gateway->power($server, $action);

        return new StepOutcome(true, null, $action->value, before: $before);
    }

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        return $outcome->success && $this->waiter->reaches($server, $this->action($step), $outcome->before);
    }

    /** Only makes the check more exact, so a failure here must not stop the restart. */
    private function stateBefore(Server $server): ?ServerResources
    {
        try {
            return $this->gateway->resources($server);
        } catch (Throwable) {
            return null;
        }
    }

    private function action(PlanStep $step): PowerAction
    {
        return PowerAction::tryFrom(StepParams::of($step)->string('action'))
            ?? throw new InvalidPlan('param_value', ['param' => 'action']);
    }
}
