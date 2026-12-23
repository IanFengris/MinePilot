<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai;

use InvalidArgumentException;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\Providers\AdapterDependencies;
use MinePilot\Ai\Providers\AnthropicAdapter;
use MinePilot\Ai\Providers\ChatGptPlanAdapter;
use MinePilot\Ai\Providers\GeminiAdapter;
use MinePilot\Ai\Providers\OllamaAdapter;
use MinePilot\Ai\Providers\OpenAiAdapter;
use MinePilot\Ai\Providers\OpenRouterAdapter;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;

/**
 * Builds the adapter for a connection. To add a provider, add its adapter class to MAP
 * (recipe: plan section 2.8). It never reads credentials itself; the adapter does.
 */
final class ProviderFactory
{
    /** @var array<string, class-string<ProviderAdapter>> adapters by ProviderType value */
    private const MAP = [
        ProviderType::OpenAi->value => OpenAiAdapter::class,
        ProviderType::ChatGptPlan->value => ChatGptPlanAdapter::class,
        ProviderType::Anthropic->value => AnthropicAdapter::class,
        ProviderType::Gemini->value => GeminiAdapter::class,
        ProviderType::OpenRouter->value => OpenRouterAdapter::class,
        ProviderType::Ollama->value => OllamaAdapter::class,
    ];

    public function __construct(private readonly AdapterDependencies $dependencies)
    {
    }

    public function for(AiConnection $connection): ProviderAdapter
    {
        $class = self::MAP[$connection->provider->value]
            ?? throw new InvalidArgumentException('No adapter for provider '.$connection->provider->value);

        return new $class($connection, $this->dependencies);
    }
}
