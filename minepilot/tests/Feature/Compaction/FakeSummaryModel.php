<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Compaction;

use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\Message;
use MinePilot\Conversation\Compaction\SummaryModel;
use MinePilot\Enums\MessageRole;
use MinePilot\Tests\Fakes\FakeProviderAdapter;

/** Routes the summary call to a scripted FakeProviderAdapter, like the real model would be called. */
final class FakeSummaryModel implements SummaryModel
{
    public function __construct(public readonly FakeProviderAdapter $adapter)
    {
    }

    public function summarize(int $userId, string $systemPrompt, string $transcript): string
    {
        $request = new ChatRequest('light-model', $systemPrompt, [new Message(MessageRole::User, $transcript)], [], 1000, false);

        return trim($this->adapter->chat($request)->text);
    }
}
