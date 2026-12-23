<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Plans\Exceptions\InvalidPlan;

/**
 * Typed, strict reader of a step's params. Unknown keys and wrong types are refused so that two
 * different-looking plans can never do the same thing (the hash covers the params exactly).
 */
final readonly class StepParams
{
    /** @param array<string, mixed> $params */
    public function __construct(private array $params)
    {
    }

    public static function of(PlanStep $step): self
    {
        return new self($step->params);
    }

    /** @param list<string> $allowed
     * @throws InvalidPlan */
    public function allowOnly(array $allowed): self
    {
        foreach (array_keys($this->params) as $key) {
            if (! in_array((string) $key, $allowed, true)) {
                throw new InvalidPlan('param_unknown', ['param' => (string) $key]);
            }
        }

        return $this;
    }

    /** @throws InvalidPlan */
    public function string(string $key, bool $allowEmpty = false): string
    {
        $value = $this->params[$key] ?? null;
        if (! is_string($value)) {
            throw new InvalidPlan('param_missing', ['param' => $key]);
        }
        if (! $allowEmpty && trim($value) === '') {
            throw new InvalidPlan('param_empty', ['param' => $key]);
        }

        return $value;
    }

    /**
     * @return list<string>
     *
     * @throws InvalidPlan
     */
    public function stringList(string $key): array
    {
        $value = $this->params[$key] ?? null;
        if (! is_array($value) || $value === []) {
            throw new InvalidPlan('param_missing', ['param' => $key]);
        }

        $list = [];
        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                throw new InvalidPlan('param_value', ['param' => $key]);
            }
            $list[] = $item;
        }

        return $list;
    }
}
