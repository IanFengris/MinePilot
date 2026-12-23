<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Enums\StepType;
use MinePilot\Plans\Exceptions\InvalidPlan;

/**
 * Turns the raw arguments of propose_plan into a PlanProposal. Strict: unknown keys, wrong types and
 * oversize values are refused. Knows nothing about the server; PlanStepChecker does that part.
 */
final class PlanProposalParser
{
    /** Used when the matching config key is missing. */
    private const DEFAULT_MAX_STEPS = 25;
    private const DEFAULT_MAX_TITLE = 200;
    private const DEFAULT_MAX_TEXT = 500;
    private const DEFAULT_MAX_EXCLUSIONS = 50;

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @throws InvalidPlan
     */
    public function parse(array $arguments): PlanProposal
    {
        $this->allowOnly($arguments, ['title', 'steps', 'exclusions'], 'plan');

        $title = $arguments['title'] ?? null;
        $maxTitle = (int) config('minepilot.plan_title_max_length', self::DEFAULT_MAX_TITLE);
        if (! is_string($title) || trim($title) === '' || mb_strlen($title) > $maxTitle) {
            throw new InvalidPlan('bad_title');
        }

        return new PlanProposal(trim($title), $this->steps($arguments['steps'] ?? null), $this->exclusions($arguments['exclusions'] ?? []));
    }

    /**
     * @return list<PlanStep>
     *
     * @throws InvalidPlan
     */
    private function steps(mixed $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            throw new InvalidPlan('empty_plan');
        }
        $max = (int) config('minepilot.plan_max_steps', self::DEFAULT_MAX_STEPS);
        if (count($raw) > $max) {
            throw new InvalidPlan('too_many_steps', ['max' => $max]);
        }

        $steps = [];
        foreach (array_values($raw) as $index => $item) {
            $steps[] = $this->step($index, $item);
        }

        return $steps;
    }

    private function step(int $index, mixed $item): PlanStep
    {
        $where = 'steps['.$index.']';
        if (! is_array($item)) {
            throw new InvalidPlan('bad_proposal', ['reason' => $where]);
        }
        $this->allowOnly($item, ['type', 'params', 'reason'], $where);

        $type = is_string($item['type'] ?? null) ? StepType::tryFrom($item['type']) : null;
        if ($type === null) {
            throw new InvalidPlan('unknown_step_type', ['type' => is_string($item['type'] ?? null) ? $item['type'] : '']);
        }
        $reason = $item['reason'] ?? null;
        if (! is_array($item['params'] ?? null) || ! is_string($reason)
            || mb_strlen($reason) > (int) config('minepilot.plan_text_max_length', self::DEFAULT_MAX_TEXT)) {
            throw new InvalidPlan('bad_proposal', ['reason' => $where.'.params/reason']);
        }

        return new PlanStep($index, $type, $item['params'], $reason);
    }

    /**
     * @return list<string>
     *
     * @throws InvalidPlan
     */
    private function exclusions(mixed $raw): array
    {
        if (! is_array($raw) || count($raw) > (int) config('minepilot.plan_max_exclusions', self::DEFAULT_MAX_EXCLUSIONS)) {
            throw new InvalidPlan('bad_exclusions');
        }

        $max = (int) config('minepilot.plan_text_max_length', self::DEFAULT_MAX_TEXT);
        $list = [];
        foreach ($raw as $item) {
            if (! is_string($item) || trim($item) === '' || mb_strlen($item) > $max) {
                throw new InvalidPlan('bad_exclusions');
            }
            $list[] = trim($item);
        }

        return $list;
    }

    /**
     * @param  array<int|string, mixed>  $data
     * @param  list<string>  $allowed
     */
    private function allowOnly(array $data, array $allowed, string $where): void
    {
        foreach (array_keys($data) as $key) {
            if (! in_array((string) $key, $allowed, true)) {
                throw new InvalidPlan('bad_proposal', ['reason' => $where.'.'.$key]);
            }
        }
    }
}
