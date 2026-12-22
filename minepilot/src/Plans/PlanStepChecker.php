<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\PathGuard;
use MinePilot\Conversation\Exclusions;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Tools\Server\PathExcluded;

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
        private readonly PathGuard $guard,
    ) {
    }

    /**
     * Every step is previewed against the CURRENT server state, so two file steps on one path would carry a
     * stale base hash (or fail at propose). Such a plan is refused; the AI must merge them (review R-2 S9).
     *
     * @param  list<PlanStep>  $steps
     *
     * @throws InvalidPlan
     */
    public function assertDistinctPaths(array $steps): void
    {
        $seen = [];
        foreach ($steps as $step) {
            if (! $step->type->isFileStep()) {
                continue;
            }
            try {
                $paths = array_unique(array_map(fn (string $raw): string => $this->guard->assertAllowed($raw), $this->handlers->get($step->type)->paths($step)));
            } catch (MinePilotException $e) {
                throw InvalidPlan::forStep($step->index, $step->type->value, $e);
            }
            foreach ($paths as $path) {
                if (isset($seen[$path])) {
                    throw InvalidPlan::forStep($step->index, $step->type->value, new InvalidPlan('same_path_twice', ['path' => $path]));
                }
                $seen[$path] = true;
            }
        }
    }

    /**
     * A plan may not touch a path the user excluded (a path or glob; R-3 S9). Checked on the AI's own steps.
     *
     * @param  list<PlanStep>  $steps
     * @param  list<string>  $exclusions
     *
     * @throws InvalidPlan
     */
    public function assertNotExcluded(array $steps, array $exclusions): void
    {
        if ($exclusions === []) {
            return;
        }

        foreach ($steps as $step) {
            try {
                foreach ($this->handlers->get($step->type)->paths($step) as $raw) {
                    $path = $this->guard->assertAllowed($raw);
                    if (Exclusions::matches($path, $exclusions)) {
                        throw new PathExcluded($path);
                    }
                }
            } catch (MinePilotException $e) {
                throw InvalidPlan::forStep($step->index, $step->type->value, $e);
            }
        }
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
