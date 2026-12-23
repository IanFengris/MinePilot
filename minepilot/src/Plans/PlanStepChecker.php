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
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Server\Contracts\ServerGateway;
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
        private readonly ServerGateway $gateway,
        private readonly ContentResolver $content,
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
     * A plan may not touch a path the user excluded (a path or glob; R-3 S9), nor delete, move or extract into
     * a folder that holds one. Checked on the AI's own steps. Without $server nothing is read, so only what the
     * path text shows is refused; with $server, folders are told from files and an install target is resolved.
     *
     * @param  list<PlanStep>  $steps
     * @param  list<string>  $exclusions
     *
     * @throws InvalidPlan
     */
    public function assertNotExcluded(array $steps, array $exclusions, ?Server $server = null): void
    {
        if ($exclusions === []) {
            return;
        }

        foreach ($steps as $step) {
            try {
                $this->assertStepNotExcluded($step, $exclusions, $server);
            } catch (MinePilotException $e) {
                throw InvalidPlan::forStep($step->index, $step->type->value, $e);
            }
        }
    }

    /**
     * @param  list<string>  $exclusions
     *
     * @throws MinePilotException
     */
    private function assertStepNotExcluded(PlanStep $step, array $exclusions, ?Server $server): void
    {
        $paths = array_map(fn (string $raw): string => $this->guard->assertAllowed($raw), $this->handlers->get($step->type)->paths($step));
        // The install target is not in paths(): it is only known after asking the content source.
        if ($step->type === StepType::ContentInstall && $server !== null) {
            $params = StepParams::of($step);
            $paths[] = $this->guard->assertAllowed($this->content->resolve(
                $server,
                $params->string('source'),
                $params->string('project_id'),
                $params->string('version_id'),
            )->path());
        }
        foreach ($paths as $path) {
            if (Exclusions::matches($path, $exclusions)) {
                throw new PathExcluded($path);
            }
        }

        if ($step->type === StepType::ArchiveExtract) {
            // Extraction can write anything into the archive's folder.
            $folder = str_contains($paths[0], '/') ? substr($paths[0], 0, (int) strrpos($paths[0], '/')) : '';
            if (Exclusions::below($folder, $exclusions, true)) {
                throw new InvalidPlan('contains_excluded', ['path' => $folder === '' ? __('minepilot::plans.diff.root') : $folder]);
            }

            return;
        }

        $whole = match ($step->type) {
            StepType::FileDelete => $paths,
            StepType::FileRename => [$paths[0]],
            default => [],
        };
        foreach ($whole as $path) {
            if (Exclusions::below($path, $exclusions, false)
                || ($server !== null && Exclusions::below($path, $exclusions, true) && $this->isFolder($server, $path))) {
                throw new InvalidPlan('contains_excluded', ['path' => $path]);
            }
        }
    }

    /** A name says nothing ("plugins/Old.jar" may be a folder), so the parent is listed. */
    private function isFolder(Server $server, string $path): bool
    {
        $slash = strrpos($path, '/');
        foreach ($this->gateway->listDirectory($server, $slash === false ? '' : substr($path, 0, $slash)) as $entry) {
            if ($entry->path === $path) {
                return $entry->isDir;
            }
        }

        return false;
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
