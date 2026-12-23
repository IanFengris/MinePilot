<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Plans\Plan;

/**
 * Cheap token arithmetic for the context meter and the compaction decision (plan 8.8).
 * Estimates are deliberately rough (characters / 4); a real provider count wins when it is known.
 */
final class TokenCounter
{
    /** Average characters per token used for estimates. */
    private const CHARS_PER_TOKEN = 4;

    public function estimate(string $text): int
    {
        return (int) ceil(strlen($text) / self::CHARS_PER_TOKEN);
    }

    /** Tokens the next request will need: current prompt size plus the room kept for the answer. */
    public function used(ConversationState $state, ?ModelInfo $model = null): int
    {
        return ($this->lastProviderInput($state, $model) ?? $this->estimateState($state, $model)) + $this->responseReserve();
    }

    /** Share of the model's context window that is in use (0.0 .. 1.0+). */
    public function ratio(ConversationState $state, ModelInfo $model): float
    {
        return $model->contextWindow > 0 ? $this->used($state, $model) / $model->contextWindow : 1.0;
    }

    /** True when the conversation should be compacted before the next model call. */
    public function needsCompaction(ConversationState $state, ModelInfo $model): bool
    {
        return $this->ratio($state, $model) >= (float) config('minepilot.compaction_threshold');
    }

    /** Estimate of summary, unsummarised messages and the structured state that is re-injected every turn. */
    public function estimateState(ConversationState $state, ?ModelInfo $model = null): int
    {
        $text = (string) $state->summary;
        $attached = 0;
        foreach (array_slice($state->messages, $state->summarizedUntil) as $message) {
            $text .= $message->text.json_encode($message->toolCalls);
            $attached += $message->attachmentTokens;
        }

        $structured = [
            $state->exclusions,
            array_map(static fn ($grant): array => $grant->toArray(), $state->readGrants),
            array_map(static fn (Plan $plan): array => self::planDigest($plan), $state->plans),
            $state->mode->value,
        ];

        return $this->estimate($text.json_encode($structured)) + $this->sent($attached, $model);
    }

    /** All attachments together get at most a quarter of the window, see AttachmentService::textLimit(). */
    private function sent(int $attachmentTokens, ?ModelInfo $model): int
    {
        return $model === null ? $attachmentTokens : min($attachmentTokens, intdiv($model->contextWindow, self::CHARS_PER_TOKEN));
    }

    /**
     * What the model is told about a plan; previews and diffs are never sent, so they are not counted.
     *
     * @return array<int, mixed>
     */
    private static function planDigest(Plan $plan): array
    {
        return [
            $plan->title,
            $plan->exclusions,
            array_map(static fn ($step): array => [$step->type->value, $step->reason], $plan->steps),
        ];
    }

    /**
     * Input tokens of the newest main-agent answer plus an estimate of that answer and everything added since,
     * but only while that number still describes the prompt: after a compaction the older figure is too high,
     * so it is ignored until a newer answer arrives. An answer without a count (0) says nothing and is skipped.
     */
    private function lastProviderInput(ConversationState $state, ?ModelInfo $model): ?int
    {
        $compactedAt = null;
        foreach ($state->activity as $event) {
            if ($event->type === ActivityType::Compaction && ($compactedAt === null || $event->startedAt > $compactedAt)) {
                $compactedAt = $event->startedAt;
            }
        }

        $since = '';
        $attached = 0;
        foreach (array_reverse($state->messages) as $message) {
            $since .= $message->text.json_encode($message->toolCalls);
            $attached += $message->attachmentTokens;
            if ($message->role === MessageRole::Assistant && $message->agentId === 'main' && ($message->usage->inputTokens ?? 0) > 0) {
                if ($compactedAt !== null && $message->createdAt <= $compactedAt) {
                    return null;
                }
                // The count already holds the earlier attachments, and all of them together share one limit.
                $all = array_sum(array_map(static fn ($m): int => $m->attachmentTokens, array_slice($state->messages, $state->summarizedUntil)));
                $added = $this->sent($all, $model) - $this->sent(max(0, $all - $attached), $model);

                return $message->usage->inputTokens + $this->estimate($since) + $added;
            }
        }

        return null;
    }

    private function responseReserve(): int
    {
        return (int) config('minepilot.response_reserve_tokens');
    }
}
