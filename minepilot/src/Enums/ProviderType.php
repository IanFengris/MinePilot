<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Supported AI providers. There is intentionally no Claude subscription login type. */
enum ProviderType: string
{
    case OpenAi = 'openai';
    case ChatGptPlan = 'chatgpt_plan';
    case Anthropic = 'anthropic';
    case Gemini = 'gemini';
    case OpenRouter = 'openrouter';
    case Ollama = 'ollama';

    public function label(): string
    {
        return __('minepilot::enums.provider_type.'.$this->value);
    }

    public function defaultAuthType(): AuthType
    {
        return $this === self::ChatGptPlan ? AuthType::OAuth : AuthType::ApiKey;
    }

    /** Ollama is self-hosted and needs a base URL instead of a key. */
    public function requiresBaseUrl(): bool
    {
        return $this === self::Ollama;
    }
}
