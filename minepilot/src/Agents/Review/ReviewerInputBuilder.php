<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents\Review;

use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanStep;
use MinePilot\Security\SecretRedactor;

/**
 * Builds what the reviewer sees: the plan as JSON inside <plan_under_review> tags. Every string is
 * redacted first (file content and diffs by file path rules) and cut to a share of
 * minepilot.reviewer_input_max_chars. JSON encoding keeps plan text from forging the closing tag.
 */
final class ReviewerInputBuilder
{
    public const TAG = 'plan_under_review';
    private const DEFAULT_MAX_CHARS = 20000;
    private const MIN_FIELD_CHARS = 200;

    public function __construct(private readonly SecretRedactor $redactor)
    {
    }

    public function build(Plan $plan): string
    {
        $cap = max(self::MIN_FIELD_CHARS, intdiv((int) config('minepilot.reviewer_input_max_chars', self::DEFAULT_MAX_CHARS), count($plan->steps) + 1));

        $data = [
            'title' => $this->text($plan->title, $cap),
            'steps' => array_map(fn (PlanStep $step): array => $this->step($step, $cap), $plan->steps),
            'exclusions' => array_map(fn (string $path): string => $this->text($path, $cap), $plan->exclusions),
        ];

        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return '<'.self::TAG.'>'."\n".str_replace('</', '<\/', $json)."\n".'</'.self::TAG.'>';
    }

    /** @return array<string, mixed> */
    private function step(PlanStep $step, int $cap): array
    {
        $path = is_string($step->params['path'] ?? null) ? $step->params['path'] : '';

        return [
            'index' => $step->index,
            'type' => $step->type->value,
            'risk' => $step->risk->value,
            'reason' => $this->text($step->reason, $cap),
            'params' => $this->params($step->params, $path, $cap),
            'preview_summary' => $step->preview === null ? null : $this->text($step->preview->summary, $cap),
            'diff' => $step->preview?->diff === null ? null : $this->file($path, $step->preview->diff, $cap),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $params
     * @return array<array-key, mixed>
     */
    private function params(array $params, string $path, int $cap): array
    {
        $out = [];
        foreach ($params as $key => $value) {
            $out[$key] = match (true) {
                is_array($value) => $this->params($value, $path, $cap),
                is_string($value) => $key === 'content' ? $this->file($path, $value, $cap) : $this->text($value, $cap),
                default => $value,
            };
        }

        return $out;
    }

    private function file(string $path, string $content, int $cap): string
    {
        return $this->cut($this->redactor->redactFile($path, $content), $cap);
    }

    private function text(string $text, int $cap): string
    {
        return $this->cut($this->redactor->redactText($text), $cap);
    }

    private function cut(string $text, int $cap): string
    {
        return mb_strlen($text) > $cap ? mb_substr($text, 0, $cap).'…[truncated]' : $text;
    }
}
