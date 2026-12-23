<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use LogicException;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\ProviderType;
use Throwable;

/**
 * Scripted provider for tests: returns queued responses in order (or throws queued errors)
 * and records every request. Never calls a network.
 */
final class FakeProviderAdapter implements ProviderAdapter
{
    /** @var list<ChatResponse|Throwable> */
    private array $script = [];

    /** @var list<ChatRequest> */
    public array $requests = [];

    /** @var list<ModelInfo> */
    public array $models = [];

    public ConnectionTestResult $testResult;

    public function __construct(
        private readonly ProviderType $type = ProviderType::OpenAi,
        private readonly bool $nativeWebSearch = false,
    ) {
        $this->testResult = new ConnectionTestResult(true, 'OK');
    }

    public function queue(ChatResponse|Throwable $next): self
    {
        $this->script[] = $next;

        return $this;
    }

    public function queueText(string $text, int $in = 10, int $out = 5): self
    {
        return $this->queue(new ChatResponse($text, [], new Usage($in, $out), 'end_turn'));
    }

    /** @param array<string, mixed> $arguments */
    public function queueToolCall(string $name, array $arguments = [], string $text = '', ?string $id = null): self
    {
        $call = new ToolCall($id ?? 'call_'.(count($this->script) + 1), $name, $arguments);

        return $this->queue(new ChatResponse($text, [$call], new Usage(10, 5), 'tool_use'));
    }

    public function remaining(): int
    {
        return count($this->script);
    }

    public function type(): ProviderType
    {
        return $this->type;
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $this->requests[] = $request;

        $next = array_shift($this->script);
        if ($next === null) {
            throw new LogicException('FakeProviderAdapter has no scripted response left.');
        }
        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    public function listModels(): array
    {
        return $this->models;
    }

    public function testConnection(): ConnectionTestResult
    {
        return $this->testResult;
    }

    public function supportsNativeWebSearch(): bool
    {
        return $this->nativeWebSearch;
    }
}
