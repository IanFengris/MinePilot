<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Context;

use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Enums\MessageRole;

/**
 * Keeps the message list valid for every provider: each tool call of an assistant message needs a tool result
 * right after it, and a list never starts with a tool result or ends with an assistant message. A run that was
 * interrupted (crash, compaction boundary) would otherwise make the provider reject the whole request.
 */
final class ToolPairs
{
    /**
     * @param  list<Message>  $messages
     * @return list<Message>
     */
    public function repair(array $messages): array
    {
        $messages = $this->dropLeadingResults($messages);
        $repaired = [];
        $missing = [];

        foreach ($messages as $index => $message) {
            // Gemini and Ollama send results without a call id, so placeholders go after the real results.
            if ($message->role !== MessageRole::Tool) {
                array_push($repaired, ...$missing);
                $missing = [];
            }
            $repaired[] = $message;
            if ($message->role === MessageRole::Assistant && $message->toolCalls !== []) {
                $answered = $this->answeredIds($messages, $index + 1);
                foreach ($message->toolCalls as $call) {
                    /** @var ToolCall $call */
                    if (! in_array($call->id, $answered, true)) {
                        $missing[] = new Message(MessageRole::Tool, __('minepilot::chat.tools.interrupted'), [], [], $call->id);
                    }
                }
            }
        }

        return $this->endWithUser([...$repaired, ...$missing]);
    }

    /**
     * @param  list<Message>  $messages
     * @return list<Message>
     */
    private function dropLeadingResults(array $messages): array
    {
        while ($messages !== [] && $messages[0]->role === MessageRole::Tool) {
            array_shift($messages);
        }

        return $messages;
    }

    /**
     * Tool call ids answered by the tool messages that directly follow position $from.
     *
     * @param  list<Message>  $messages
     * @return list<string>
     */
    private function answeredIds(array $messages, int $from): array
    {
        $ids = [];
        for ($i = $from; $i < count($messages) && $messages[$i]->role === MessageRole::Tool; $i++) {
            if ($messages[$i]->toolCallId !== null) {
                $ids[] = $messages[$i]->toolCallId;
            }
        }

        return $ids;
    }

    /**
     * Some models refuse a request whose last message is the assistant's (no prefill), for example after a
     * finished plan wrote its summary. A short user turn makes it valid.
     *
     * @param  list<Message>  $messages
     * @return list<Message>
     */
    private function endWithUser(array $messages): array
    {
        $last = $messages === [] ? null : $messages[array_key_last($messages)];
        if ($last !== null && $last->role === MessageRole::Assistant) {
            $messages[] = new Message(MessageRole::User, __('minepilot::chat.context.continue'));
        }

        return $messages;
    }
}
