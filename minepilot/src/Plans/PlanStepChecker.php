<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use App\Models\User;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\Exceptions\InvalidPlan;

/**
 * Checks one proposed step the way plan 8.4 step 2 asks: paths and permissions, then the handler's
 * validation, then the preview (diff and base hash) and the risk label. Reads the server, never changes it.
 */
final class PlanStepChecker
{
    public function __construct(
        private readonly StepHandlerRegistry $handlers,
        private readonly StepAccessChecker $access,
        private readonly RiskAssessor $risk,
    ) {
    }

    /**
     * @return PlanStep the step with preview, base hash and risk filled in
     *
     * @throws InvalidPlan with the step number, for any problem of this step
     */
    public function check(User $user, Server $server, PlanStep $step): PlanStep
    {
        try {
            $handler = $this->handlers->get($step->type);
            $this->access->assert($user, $server, $step, $handler);
            $handler->validate($step, $server);
            $checked = $step->withPreview($handler->preview($step, $server));
        } catch (MinePilotException $e) {
            throw InvalidPlan::forStep($step->index, $step->type->value, $e);
        }

        return $checked->withRisk($this->risk->assess($checked));
    }
}
