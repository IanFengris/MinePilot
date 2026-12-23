<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Context;

use App\Models\Server;
use App\Models\User;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Security\SecretRedactor;
use MinePilot\Security\UntrustedContent;

/**
 * Turns stored messages into provider messages: everything after summarizedUntil
 * (main agent) or the agent's own list (subagent). Redacts every text and tool argument, adds attachments to
 * the user message they belong to and repairs tool call pairs. Read-only.
 */
final class ContextMessages
{
    private const MAIN_AGENT = 'main';

    public function __construct(
        private readonly SecretRedactor $redactor,
        private readonly AttachmentService $attachments,
        private readonly ToolPairs $pairs,
    ) {
    }

    /** @return list<Message> */
    public function build(ConversationState $state, Server $server, User $user, string $agentId, ?ModelInfo $model, bool $preview): array
    {
        $isMain = $agentId === self::MAIN_AGENT;
        $stored = $isMain ? array_slice($state->messages, $state->summarizedUntil) : ($state->subagents[$agentId] ?? []);

        $messages = [];
        foreach ($stored as $message) {
            $messages[] = $this->convert($message, $server, $user, $model, $preview);
        }
        $messages = $this->pairs->repair($messages);

        // The summary is in the system prompt. Some providers refuse a history that starts with the assistant.
        if ($isMain && $state->summary !== null && ($messages === [] || $messages[0]->role !== MessageRole::User)) {
            array_unshift($messages, new Message(MessageRole::User, __('minepilot::chat.context.continue')));
        }

        return $messages;
    }

    private function convert(StoredMessage $stored, Server $server, User $user, ?ModelInfo $model, bool $preview): Message
    {
        $text = $this->redactor->redactText($stored->text);

        return match ($stored->role) {
            MessageRole::User => $this->userMessage($stored, $text, $server, $user, $model, $preview),
            MessageRole::Assistant => new Message(MessageRole::Assistant, $text, [], array_map($this->redactCall(...), $stored->toolCalls)),
            default => new Message($stored->role, $text, [], [], $stored->toolCallId),
        };
    }

    private function userMessage(StoredMessage $stored, string $text, Server $server, User $user, ?ModelInfo $model, bool $preview): Message
    {
        if ($stored->attachmentIds === []) {
            return new Message(MessageRole::User, $text);
        }

        $images = [];
        $contents = [];
        foreach ($stored->attachmentIds as $id) {
            try {
                $contents = [...$contents, ...$this->attachments->forMessage($user, $server, [$id], $model)];
            } catch (MinePilotException) {
                // One attachment that no longer exists must not break the conversation or hide the others.
            }
        }

        foreach ($contents as $content) {
            $name = $this->redactor->redactText($content->name);
            if ($content->text !== null) {
                $text .= "\n\n".UntrustedContent::wrap(__('minepilot::chat.context.attachment_source', ['name' => $name]), $content->text);
            }
            if ($content->note !== null) {
                $text .= "\n".__('minepilot::chat.context.attachment_note', ['name' => $content->name, 'note' => $content->note]);
            }
            if ($content->image !== null && ! $preview) {
                $images[] = $content->image;
            }
        }

        return new Message(MessageRole::User, $text, $images);
    }

    /** Arguments of earlier tool calls are redacted too (the user may have typed a secret into a plan). */
    private function redactCall(ToolCall $call): ToolCall
    {
        $json = json_encode($call->arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $decoded = $json === false ? null : json_decode($this->redactor->redactText($json), true);

        // SECURITY: never fall back to the raw arguments when redaction broke the JSON.
        return new ToolCall($call->id, $call->name, is_array($decoded) ? $decoded : ['note' => __('minepilot::chat.context.arguments_removed')]);
    }
}
