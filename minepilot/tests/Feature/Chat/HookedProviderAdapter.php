<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Chat;

use Closure;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Enums\ProviderType;

/** Test double: runs a callback while the provider "is answering" (for example the user pressing Stop), then delegates. */
final class HookedProviderAdapter implements ProviderAdapter
{
    public function __construct(private readonly ProviderAdapter $inner, private readonly Closure $during)
    {
    }

    public function type(): ProviderType
    {
        return $this->inner->type();
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        ($this->during)();

        return $this->inner->chat($request);
    }

    public function listModels(): array
    {
        return $this->inner->listModels();
    }

    public function testConnection(): ConnectionTestResult
    {
        return $this->inner->testConnection();
    }

    public function supportsNativeWebSearch(): bool
    {
        return $this->inner->supportsNativeWebSearch();
    }
}
