<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents\Review;

use MinePilot\Plans\Contracts\PlanReviewer;
use MinePilot\Security\SecretRedactor;

/** Turns the reviewer's text into {verdict, notes}, or null when it is not the strict JSON we asked for. */
final class ReviewerVerdictParser
{
    private const MAX_NOTES = 10;
    private const MAX_NOTE_CHARS = 500;

    public function __construct(private readonly SecretRedactor $redactor)
    {
    }

    /** @return array{verdict: string, notes: list<string>}|null */
    public function parse(string $text): ?array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }

        $data = json_decode(substr($text, $start, $end - $start + 1), true);
        if (! is_array($data) || ! in_array($data['verdict'] ?? null, [PlanReviewer::VERDICT_OK, PlanReviewer::VERDICT_CONCERNS], true)) {
            return null;
        }

        $notes = [];
        foreach (is_array($data['notes'] ?? null) ? $data['notes'] : [] as $note) {
            if (is_string($note) && trim($note) !== '' && count($notes) < self::MAX_NOTES) {
                $notes[] = mb_substr($this->redactor->redactText(trim($note)), 0, self::MAX_NOTE_CHARS);
            }
        }

        return ['verdict' => $data['verdict'], 'notes' => $notes];
    }
}
