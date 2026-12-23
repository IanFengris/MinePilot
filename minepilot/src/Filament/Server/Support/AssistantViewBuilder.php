<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use App\Models\Server;
use App\Models\User;
use MinePilot\Agents\ModelResolver;
use MinePilot\Agents\ProviderSource;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Chat\ChatService;
use MinePilot\Conversation\ContextMeterData;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Models\AiConnection;

/**
 * Reads the conversation and what the header needs. Never changes anything.
 * SECURITY: the AI connection (with its credentials) stays inside this class.
 */
final class AssistantViewBuilder
{
    public function __construct(
        private readonly ChatService $chat,
        private readonly ProviderSource $providers,
        private readonly ModelCatalog $catalog,
        private readonly ModelResolver $resolver,
        private readonly AssistantBanners $banners,
        private readonly MessagePresenter $presenter,
    ) {
    }

    public function build(User $user, Server $server): AssistantView
    {
        try {
            $state = $this->chat->conversation($user, $server);
        } catch (MinePilotException $e) {
            return new AssistantView(null, [$this->banners->blocked($e)]);
        }

        $connection = $this->providers->connectionFor($user);

        return new AssistantView(
            state: $state,
            banners: $this->banners->forServer($server, $connection !== null, (bool) $user->isRootAdmin()),
            hasConnection: $connection !== null,
            messages: $this->presenter->visible($state),
            models: $connection === null ? [] : $this->modelOptions($connection),
            meter: $connection === null ? null : ContextMeterData::from($state, $this->resolver->resolve($state, $connection)),
        );
    }

    /** @return array<string, string> */
    private function modelOptions(AiConnection $connection): array
    {
        $options = [];
        foreach ($this->catalog->forProvider($connection) as $model) {
            $options[$model->id] = __('minepilot::assistant.header.model_option', [
                'label' => $model->label,
                'tier' => __('minepilot::enums.model_tier.'.$model->tier->value),
            ]);
        }

        return $options;
    }
}
