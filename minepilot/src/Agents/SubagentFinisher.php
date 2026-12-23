<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Support\Str;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\Contracts\ResumesAgent;
use MinePilot\Plans\Execution\StaleRun;
use MinePilot\Support\Clock;
use MinePilot\Tools\Flow\SpawnSubagentsTool;

/**
 * Last step of flow 8.7: once every subagent of a spawn call is finished, writes ONE tool result message with all
 * reports (replacing the placeholder of the spawn_subagents call) and resumes the main agent. Does nothing
 * when the conversation or run changed, was cancelled, or the reports were already delivered.
 */
final class SubagentFinisher
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly SubagentReportBuilder $reports,
        private readonly ResumesAgent $resumes,
        private readonly Clock $clock,
        private readonly ActivityEvents $activity,
    ) {
    }

    /** @param list<string> $agentIds */
    public function finish(SubagentRunRef $ref, string $token, array $agentIds): void
    {
        $deliver = false;
        try {
            $this->store->updateIfExists($ref->userId, $ref->serverId, function (ConversationState $state) use ($ref, $token, $agentIds, &$deliver): void {
                $ref->assertCurrent($state);
                // SECURITY: after Stop nothing may be resumed; the run is closed to idle instead (S2).
                if ($state->cancelRequested) {
                    $this->close($state, $ref, $token);
                    $this->forget($state, $agentIds);

                    return;
                }
                // Safety net (R-4 B2): a waiting or executing run still gets the reports, but is not resumed here;
                // the user's answer or the end of the execution does that.
                $resumable = $state->runStatus === RunStatus::Running;
                if (! $resumable && $state->runStatus !== RunStatus::WaitingForUser && $state->runStatus !== RunStatus::Executing) {
                    throw new StaleRun();
                }
                $text = $this->reports->format($token, $this->reports->collect($state, $token, $agentIds));
                $deliver = $this->deliver($state, $token, $text) && $resumable;
                $this->forget($state, $agentIds);
            });
        } catch (StaleRun) {
            return;
        }

        if ($deliver) {
            $this->resumes->resume($ref->userId, $ref->serverId, $ref->conversationId, $ref->runId);
        }
    }

    /**
     * The transcripts are only needed until the report exists; kept, they would be saved again with every change.
     *
     * @param list<string> $agentIds
     */
    private function forget(ConversationState $state, array $agentIds): void
    {
        $state->subagents = array_diff_key($state->subagents, array_flip($agentIds));
    }

    /** Stop was pressed while subagents worked: answer the placeholder, record "stopped" and give the run back. */
    private function close(ConversationState $state, SubagentRunRef $ref, string $token): void
    {
        try {
            $this->deliver($state, $token, __('minepilot::chat.tools.skipped_stopped'));
        } catch (StaleRun) {
            // No call is waiting for these reports: only the run has to be closed.
        }
        $state->activity[] = $this->activity->instant(
            new RunRef($ref->userId, $ref->serverId, $ref->conversationId, $ref->runId),
            ActivityType::Stopped,
            ActivityStatus::Cancelled,
            __('minepilot::chat.activity.stopped'),
        );
        $state->runStatus = RunStatus::Idle;
        $state->cancelRequested = false;
    }

    /** Returns false when the reports of this batch were already delivered. */
    private function deliver(ConversationState $state, string $token, string $text): bool
    {
        $done = SubagentMarkers::done($token);
        $running = SubagentMarkers::running($token);
        foreach ($state->messages as $index => $message) {
            if (str_contains($message->text, $done)) {
                return false;
            }
            if ($message->role === MessageRole::Tool && str_contains($message->text, $running)) {
                $state->messages[$index] = $this->toolMessage($message->toolCallId, $text);

                return true;
            }
        }

        $callId = $this->unansweredCallId($state);
        if ($callId === null) {
            throw new StaleRun();
        }
        $state->messages[] = $this->toolMessage($callId, $text);

        return true;
    }

    /** The orchestrator did not store a placeholder: answer the last spawn_subagents call that has no result yet. */
    private function unansweredCallId(ConversationState $state): ?string
    {
        $answered = [];
        foreach ($state->messages as $message) {
            if ($message->role === MessageRole::Tool && $message->toolCallId !== null) {
                $answered[$message->toolCallId] = true;
            }
        }
        foreach (array_reverse($state->messages) as $message) {
            foreach ($message->toolCalls as $call) {
                /** @var ToolCall $call */
                if ($call->name === SpawnSubagentsTool::NAME && ! isset($answered[$call->id])) {
                    return $call->id;
                }
            }
        }

        return null;
    }

    private function toolMessage(?string $callId, string $text): StoredMessage
    {
        return new StoredMessage(
            id: (string) Str::uuid(),
            role: MessageRole::Tool,
            text: $text,
            createdAt: $this->clock->now(),
            toolCallId: $callId,
        );
    }
}
