<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Compaction;

use App\Models\User;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Ai\ProviderFactory;
use MinePilot\Connections\ConnectionService;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Exceptions\ProviderError;

/** Summarises with the light-tier model of the user's default connection (nearest tier if there is none). */
final class ConnectionSummaryModel implements SummaryModel
{
    public function __construct(
        private readonly ConnectionService $connections,
        private readonly ModelCatalog $catalog,
        private readonly ProviderFactory $providers,
    ) {
    }

    public function summarize(int $userId, string $systemPrompt, string $transcript): string
    {
        $user = User::query()->find($userId);
        $connection = $user === null ? null : $this->connections->defaultFor($user);
        if ($connection === null) {
            throw new ProviderError(ProviderError::KIND_AUTH, 'No default AI connection');
        }

        $request = new ChatRequest(
            $this->lightModelId($this->catalog->forProvider($connection), (string) $connection->default_model),
            $systemPrompt,
            [new Message(MessageRole::User, $transcript)],
            [],
            (int) config('minepilot.response_reserve_tokens'),
            false,
        );

        return trim($this->providers->for($connection)->chat($request)->text);
    }

    /** @param list<\MinePilot\Ai\Dto\ModelInfo> $models */
    private function lightModelId(array $models, string $fallback): string
    {
        foreach ([ModelTier::Light, ModelTier::Standard, ModelTier::Reasoning] as $tier) {
            foreach ($models as $model) {
                if ($model->tier === $tier) {
                    return $model->id;
                }
            }
        }

        return $fallback;
    }
}
