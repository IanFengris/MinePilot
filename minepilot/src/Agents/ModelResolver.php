<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Ai\AutoModelSelector;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Ai\StaticModelCatalog;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ModelTier;
use MinePilot\Models\AiConnection;

/**
 * Decides which model one step uses: the user's manual pick wins (R11), otherwise AutoModelSelector chooses a
 * tier. A manual pick that the connection no longer offers (the user switched provider) falls back to Auto.
 * Never calls the provider except through ModelCatalog.
 */
final class ModelResolver
{
    /** The value of ConversationState::$modelSelection that means "choose for me". */
    public const AUTO = 'auto';

    public function __construct(private readonly AutoModelSelector $auto, private readonly ModelCatalog $catalog)
    {
    }

    public function resolve(ConversationState $state, AiConnection $connection): ModelInfo
    {
        $models = $this->catalog->forProvider($connection);

        if ($state->modelSelection !== self::AUTO) {
            $manual = $this->find($models, $state->modelSelection);
            if ($manual !== null) {
                return $manual;
            }
        }

        $id = $this->auto->pick($state, $connection);

        return $this->find($models, $id) ?? $this->unknown($id);
    }

    /** @param list<ModelInfo> $models */
    private function find(array $models, string $id): ?ModelInfo
    {
        foreach ($models as $model) {
            if ($model->id === $id) {
                return $model;
            }
        }

        return null;
    }

    /** A model the catalog does not list: assume a plain text model with the default context window. */
    private function unknown(string $id): ModelInfo
    {
        return new ModelInfo($id, $id, ModelTier::Standard, StaticModelCatalog::DEFAULT_CONTEXT_WINDOW, false, true);
    }
}
