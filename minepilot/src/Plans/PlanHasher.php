<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

/**
 * The fingerprint of an exact plan: sha256 of the canonical JSON (keys sorted) of every step's index,
 * type, params and base sha256, plus the exclusions. An approval is valid only for this fingerprint.
 * Titles, reasons, previews, reviewer notes, status and execution id are NOT part of it.
 */
final class PlanHasher
{
    public function hash(Plan $plan): string
    {
        return hash('sha256', $this->canonicalJson($plan));
    }

    /** The exact string that is hashed (useful in tests and logs of ids only; it contains file content). */
    public function canonicalJson(Plan $plan): string
    {
        $steps = [];
        foreach ($plan->steps as $step) {
            $steps[] = [
                'index' => $step->index,
                'type' => $step->type->value,
                'params' => $step->params,
                'base_sha256' => $step->baseSha256,
            ];
        }

        return json_encode(
            $this->sortKeys(['steps' => $steps, 'exclusions' => $plan->exclusions]),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /** Sorts the keys of every associative array; lists keep their order (the order of steps matters). */
    private function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sorted = array_map(fn (mixed $item): mixed => $this->sortKeys($item), $value);
        if (! array_is_list($sorted)) {
            ksort($sorted, SORT_STRING);
        }

        return $sorted;
    }
}
