<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents\Review;

use App\Models\User;
use MinePilot\Agents\Review\Contracts\ReviewerAi;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Ai\ProviderFactory;
use MinePilot\Connections\ConnectionService;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Models\AiConnection;

/**
 * Sends the reviewer prompt to the user's default connection with a light model (standard as
 * fallback). No tools and no web search: the reviewer can only read the text it is given.
 */
final class ProviderReviewerAi implements ReviewerAi
{
    private const DEFAULT_MAX_OUTPUT_TOKENS = 4000;

    public function __construct(
        private readonly ConnectionService $connections,
        private readonly ModelCatalog $catalog,
        private readonly ProviderFactory $providers,
    ) {
    }

    public function ask(User $user, string $systemPrompt, string $input): string
    {
        $connection = $this->connections->defaultFor($user) ?? throw new ReviewerUnavailable('No AI connection');

        $request = new ChatRequest(
            $this->model($connection),
            $systemPrompt,
            [new Message(MessageRole::User, $input)],
            [],
            (int) config('minepilot.reviewer_max_output_tokens', self::DEFAULT_MAX_OUTPUT_TOKENS),
            false,
        );

        return $this->providers->for($connection)->chat($request)->text;
    }

    private function model(AiConnection $connection): string
    {
        $models = $this->catalog->forProvider($connection);

        foreach ([ModelTier::Light, ModelTier::Standard] as $tier) {
            foreach ($models as $model) {
                if ($model->tier === $tier) {
                    return $model->id;
                }
            }
        }

        return $models[0]->id ?? (string) $connection->default_model;
    }
}
