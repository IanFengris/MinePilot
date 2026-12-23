<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use Illuminate\Support\Str;
use MinePilot\Conversation\Compaction\StaleCompaction;
use MinePilot\Conversation\Compaction\SummaryModel;
use MinePilot\Conversation\Compaction\TranscriptBuilder;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Security\SecretRedactor;
use MinePilot\Security\UntrustedContent;
use MinePilot\Support\Clock;
use MinePilot\Support\PromptLibrary;

/**
 * Replaces old messages by a summary (plan 8.8). Mode, read grants, plans and exclusions live in the
 * structured state and are never read from or written to by the summary.
 */
final class Compactor
{
    /** The newest messages that always stay verbatim. */
    public const KEEP_RECENT_MESSAGES = 6;

    private const MAIN_AGENT = 'main';

    public function __construct(
        private readonly ConversationStore $store,
        private readonly SummaryModel $model,
        private readonly TranscriptBuilder $transcripts,
        private readonly SecretRedactor $redactor,
        private readonly PromptLibrary $prompts,
        private readonly Clock $clock,
    ) {
    }

    /** @return bool true when a summary was stored; false (nothing changed) when stale, too short or the provider failed */
    public function compact(int $userId, int $serverId, string $conversationId, string $runId): bool
    {
        $state = $this->store->get($userId, $serverId);
        $until = $state === null ? 0 : $this->beforeResults($state, count($state->messages) - self::KEEP_RECENT_MESSAGES);
        if ($state === null || ! $this->matches($state, $conversationId, $runId) || $until <= $state->summarizedUntil) {
            return false;
        }

        $from = $state->summarizedUntil;
        $slice = array_slice($state->messages, $from, $until - $from);
        // The transcript is capped; only the messages that fit are summarised now, the rest on the next round.
        $slice = array_slice($slice, 0, $this->transcripts->fitCount($state->summary, $slice));
        $until = $this->beforeResults($state, $from + count($slice));
        if ($until <= $from) {
            return false;
        }
        $slice = array_slice($slice, 0, $until - $from);
        $transcript = $this->transcripts->build($state->summary, $slice);

        try {
            $summary = $this->model->summarize($userId, $this->prompts->get('compaction'), $transcript);
        } catch (ProviderError) {
            return false;
        }
        if ($summary === '') {
            return false;
        }

        return $this->store($userId, $serverId, $conversationId, $runId, $from, $until, $this->redactor->redactText($summary));
    }

    /** Keeps tool results with their call: alone they are dropped, and the model would never see what it just asked for. */
    private function beforeResults(ConversationState $state, int $until): int
    {
        while ($until > 0 && ($state->messages[$until] ?? null)?->role === MessageRole::Tool) {
            $until--;
        }

        return $until;
    }

    /**
     * The summary as the model must see it: quoted DATA, labelled as a note of an earlier assistant turn. The
     * context builder puts this text into an assistant- or system-role message, never into a user-role message,
     * so the summary cannot speak with the user's authority (rule 7).
     */
    public static function summaryAsData(string $summary): string
    {
        return UntrustedContent::wrap(__('minepilot::compaction.summary_source'), $summary);
    }

    private function store(int $userId, int $serverId, string $conversationId, string $runId, int $from, int $until, string $summary): bool
    {
        $startedAt = $this->clock->now();

        try {
            $saved = $this->store->updateIfExists($userId, $serverId, function (ConversationState $state) use ($conversationId, $runId, $from, $until, $summary, $startedAt): void {
                // Aborts the whole update (nothing saved) when the run or the compacted range moved on.
                if (! $this->matches($state, $conversationId, $runId) || $state->summarizedUntil !== $from) {
                    throw new StaleCompaction();
                }

                $state->summary = $summary;
                $state->summarizedUntil = $until;
                $state->activity[] = new ActivityEvent(
                    (string) Str::uuid(),
                    self::MAIN_AGENT,
                    null,
                    ActivityType::Compaction,
                    __('minepilot::compaction.event.title'),
                    ActivityStatus::Completed,
                    $startedAt,
                    $this->clock->now(),
                    null,
                    __('minepilot::compaction.event.output', ['count' => $until - $from]),
                );
            });
        } catch (StaleCompaction) {
            return false;
        }

        return $saved !== null;
    }

    private function matches(ConversationState $state, string $conversationId, string $runId): bool
    {
        return $state->id === $conversationId && $state->runId === $runId;
    }
}
