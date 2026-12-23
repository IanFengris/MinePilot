<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;

/**
 * What of the stored messages the user sees, and how text becomes safe HTML.
 * SECURITY: AI and web text is untrusted; raw HTML and unsafe links are removed.
 */
final class MessagePresenter
{
    private const MAIN_AGENT = 'main';

    /**
     * Messages of the user and the main assistant that have something to show (tool results are hidden).
     *
     * @return list<StoredMessage>
     */
    public function visible(ConversationState $state): array
    {
        return array_values(array_filter(
            $state->messages,
            static fn (StoredMessage $m): bool => $m->agentId === self::MAIN_AGENT
                && ($m->role === MessageRole::User || $m->role === MessageRole::Assistant)
                && ($m->text !== '' || $m->attachmentIds !== []),
        ));
    }

    public function html(string $markdown): string
    {
        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => (int) config('minepilot.markdown_max_nesting'),
        ], [new SafeMarkdownExtension()]);
    }

    /** Only http(s) addresses become links. */
    public function safeUrl(string $url): ?string
    {
        return Str::startsWith(Str::lower($url), ['http://', 'https://']) ? $url : null;
    }
}
