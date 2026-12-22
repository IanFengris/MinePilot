<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Compaction;

use MinePilot\Conversation\StoredMessage;
use MinePilot\Security\SecretRedactor;

/** Turns old messages (and the earlier summary) into the redacted text sent to the summariser. */
final class TranscriptBuilder
{
    public function __construct(private readonly SecretRedactor $redactor)
    {
    }

    /** @param list<StoredMessage> $messages */
    public function build(?string $previousSummary, array $messages): string
    {
        $parts = [];
        if ($previousSummary !== null && $previousSummary !== '') {
            $parts[] = __('minepilot::compaction.transcript.previous_summary')."\n".$previousSummary;
        }

        foreach ($messages as $message) {
            $line = $message->role->value.': '.$message->text;
            foreach ($message->toolCalls as $call) {
                $line .= "\n[".__('minepilot::compaction.transcript.tool_call').' '.$call->name.']';
            }
            $parts[] = $line;
        }

        // SECURITY: nothing leaves this class unredacted.
        return $this->redactor->redactText(implode("\n\n", $parts));
    }
}
