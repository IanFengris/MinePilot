<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai;

use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Models\AiConnection;

/**
 * "Auto" model choice: reasoning tier for problem words or while subagents run, standard tier in
 * Agent mode, light otherwise. Takes the first model of the tier in the connection's catalog.
 */
final class AutoModelSelector
{
    /** Words in the last user message that signal a hard problem. */
    private const HARD_PROBLEM_PATTERN = '/\b(crash|error|lag|optimi[sz]e)/i';

    public function __construct(private readonly ModelCatalog $catalog)
    {
    }

    /** @return string a model id; the connection's default model (or '') when its catalog is empty */
    public function pick(ConversationState $state, AiConnection $connection): string
    {
        $models = $this->catalog->forProvider($connection);

        foreach ($this->tierPreference($this->tier($state)) as $tier) {
            foreach ($models as $model) {
                if ($model->tier === $tier) {
                    return $model->id;
                }
            }
        }

        return $models[0]->id ?? (string) $connection->default_model;
    }

    public function tier(ConversationState $state): ModelTier
    {
        if ($state->subagents !== [] || preg_match(self::HARD_PROBLEM_PATTERN, $this->lastUserText($state)) === 1) {
            return ModelTier::Reasoning;
        }

        return $state->mode === ChatMode::Agent ? ModelTier::Standard : ModelTier::Light;
    }

    /**
     * If a provider has no model of the wanted tier, fall back to the nearest one.
     *
     * @return list<ModelTier>
     */
    private function tierPreference(ModelTier $wanted): array
    {
        return match ($wanted) {
            ModelTier::Reasoning => [ModelTier::Reasoning, ModelTier::Standard, ModelTier::Light],
            ModelTier::Standard => [ModelTier::Standard, ModelTier::Reasoning, ModelTier::Light],
            ModelTier::Light => [ModelTier::Light, ModelTier::Standard, ModelTier::Reasoning],
        };
    }

    private function lastUserText(ConversationState $state): string
    {
        foreach (array_reverse($state->messages) as $message) {
            if ($message->role === MessageRole::User) {
                return $message->text;
            }
        }

        return '';
    }
}
