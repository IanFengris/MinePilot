<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Compaction;

use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Security\SecretRedactor;

/**
 * Turns old messages (and the earlier summary) into the redacted text sent to the summariser.
 *
 * SECURITY (R-3 S7): the bodies of tool results (web pages, third-party listings, files, subagent reports) are
 * NEVER part of the transcript, only "tool name, N characters". Text from outside can therefore not be laundered
 * into the summary. The transcript is also capped (compaction_transcript_max_chars); fitCount() says how many
 * messages fit, and the Compactor summarises only those.
 */
final class TranscriptBuilder
{
    public function __construct(private readonly SecretRedactor $redactor)
    {
    }

    /** @param list<StoredMessage> $messages */
    public function build(?string $previousSummary, array $messages): string
    {
        $parts = $this->previousPart($previousSummary);
        $names = $this->toolNames($messages);
        foreach ($messages as $message) {
            $parts[] = $this->line($message, $names);
        }

        // SECURITY: nothing leaves this class unredacted.
        return $this->redactor->redactText(implode("\n\n", $parts));
    }

    /**
     * How many of the leading messages fit into the transcript cap together with the earlier summary
     * (at least 1 when there is any message: one oversized message is cut, not skipped).
     *
     * @param  list<StoredMessage>  $messages
     */
    public function fitCount(?string $previousSummary, array $messages): int
    {
        $budget = $this->cap() - $this->length($this->previousPart($previousSummary));
        $names = $this->toolNames($messages);
        $count = 0;

        foreach ($messages as $message) {
            $budget -= mb_strlen($this->line($message, $names)) + 2;
            if ($budget < 0 && $count > 0) {
                break;
            }
            $count++;
        }

        return $count;
    }

    /** @return list<string> */
    private function previousPart(?string $previousSummary): array
    {
        if ($previousSummary === null || $previousSummary === '') {
            return [];
        }

        return [mb_substr(__('minepilot::compaction.transcript.previous_summary')."\n".$previousSummary, 0, intdiv($this->cap(), 2))];
    }

    /** @param array<string, string> $names tool call id => tool name */
    private function line(StoredMessage $message, array $names): string
    {
        if ($message->role === MessageRole::Tool) {
            $name = $names[(string) $message->toolCallId] ?? __('minepilot::compaction.transcript.unknown_tool');

            return __('minepilot::compaction.transcript.tool_result', ['name' => $name, 'length' => mb_strlen($message->text)]);
        }

        $line = $message->role->value.': '.$message->text;
        foreach ($message->toolCalls as $call) {
            $line .= "\n[".__('minepilot::compaction.transcript.tool_call').' '.$call->name.']';
        }

        // Redact first, then cut, so a secret is never cut in half and left readable.
        return mb_substr($this->redactor->redactText($line), 0, $this->cap());
    }

    /**
     * @param  list<StoredMessage>  $messages
     * @return array<string, string>
     */
    private function toolNames(array $messages): array
    {
        $names = [];
        foreach ($messages as $message) {
            foreach ($message->toolCalls as $call) {
                $names[$call->id] = $call->name;
            }
        }

        return $names;
    }

    /** @param list<string> $parts */
    private function length(array $parts): int
    {
        return mb_strlen(implode("\n\n", $parts));
    }

    private function cap(): int
    {
        return max(1000, (int) config('minepilot.compaction_transcript_max_chars'));
    }
}
