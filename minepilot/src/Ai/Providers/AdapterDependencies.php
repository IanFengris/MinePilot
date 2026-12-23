<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use MinePilot\Ai\StaticModelCatalog;
use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Connections\TokenRefresher;
use MinePilot\Web\PinnedRequestOptions;

/**
 * Everything an adapter needs besides its connection. Resolved by the container (all members are
 * concrete classes), so ProviderFactory can build any adapter with `new $class($connection, $deps)`.
 */
final readonly class AdapterDependencies
{
    public function __construct(
        public ProviderHttp $http,
        public StaticModelCatalog $models,
        public OpenAiResponsesMapper $responses,
        public SseResponseReader $sse,
        public AnthropicMessageMapper $anthropic,
        public GeminiContentMapper $gemini,
        public ChatCompletionsMapper $chatCompletions,
        public OllamaChatMapper $ollama,
        public TokenRefresher $refresher,
        public UrlValidator $urls,
        public PinnedRequestOptions $pinned,
    ) {
    }
}
