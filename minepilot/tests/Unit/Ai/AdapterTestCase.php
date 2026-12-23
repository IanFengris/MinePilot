<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\ToolDefinition;
use MinePilot\Ai\Providers\AdapterDependencies;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;
use MinePilot\Tests\TestCase;
use Throwable;

/** Shared helpers for adapter tests. Every test fakes HTTP; nothing reaches a real provider. */
abstract class AdapterTestCase extends TestCase
{
    protected function deps(): AdapterDependencies
    {
        return $this->app->make(AdapterDependencies::class);
    }

    /** @param array<string, mixed> $credentials */
    protected function connection(ProviderType $provider, array $credentials = ['api_key' => 'test-key'], ?string $baseUrl = null): AiConnection
    {
        $connection = new AiConnection([
            'user_id' => 1,
            'provider' => $provider,
            'auth_type' => $provider->defaultAuthType(),
            'credentials' => $credentials,
            'base_url' => $baseUrl,
        ]);
        $connection->id = 1;

        return $connection;
    }

    /** @param list<Message>|null $messages */
    protected function chatRequest(?array $messages = null, bool $withTool = false, bool $webSearch = false): ChatRequest
    {
        $tools = $withTool
            ? [new ToolDefinition('read_file', 'Reads a file', ['type' => 'object', 'properties' => ['path' => ['type' => 'string']]])]
            : [];

        return new ChatRequest('test-model', 'You are MinePilot.', $messages ?? [new Message(MessageRole::User, 'Hello')], $tools, 1024, $webSearch);
    }

    /** The first request that was sent to the faked HTTP layer. */
    protected function sent(int $index = 0): Request
    {
        return Http::recorded()[$index][0];
    }

    /** @param callable(): mixed $call */
    protected function assertProviderError(string $kind, callable $call): void
    {
        try {
            $call();
        } catch (ProviderError $e) {
            $this->assertSame($kind, $e->kind);

            return;
        } catch (Throwable $e) {
            $this->fail('Expected ProviderError, got '.$e::class);
        }
        $this->fail('Expected ProviderError of kind '.$kind);
    }

    protected function failConnection(string $urlPattern): void
    {
        Http::fake([$urlPattern => fn () => throw new ConnectionException('refused')]);
    }
}
