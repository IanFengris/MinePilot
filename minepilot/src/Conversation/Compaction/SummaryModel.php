<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Compaction;

use Illuminate\Container\Attributes\Bind;
use MinePilot\Exceptions\ProviderError;

/** Seam between the compactor and the AI provider: one light-model call that turns a transcript into a summary. */
#[Bind(ConnectionSummaryModel::class)]
interface SummaryModel
{
    /** @throws ProviderError when the user has no connection or the provider call fails */
    public function summarize(int $userId, string $systemPrompt, string $transcript): string;
}
