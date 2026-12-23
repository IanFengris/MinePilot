<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Contracts;

use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;

/** Frozen contract (plan section 7). The only way code talks to an AI API. */
interface ProviderAdapter
{
    public function type(): ProviderType;

    /** @throws ProviderError */
    public function chat(ChatRequest $request): ChatResponse;

    /** @return list<ModelInfo> live list, falling back to resources/models/*.php */
    public function listModels(): array;

    public function testConnection(): ConnectionTestResult;

    public function supportsNativeWebSearch(): bool;
}
