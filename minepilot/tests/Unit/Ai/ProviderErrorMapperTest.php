<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Ai;

use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Support\Facades\Http;
use MinePilot\Ai\Providers\ProviderErrorMapper;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ProviderErrorMapperTest extends TestCase
{
    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string, 3: bool}> status, body, kind, oauth */
    public static function cases(): array
    {
        return [
            '401 api key' => [401, ['error' => ['message' => 'x']], ProviderError::KIND_AUTH, false],
            '401 oauth' => [401, [], ProviderError::KIND_REAUTH_REQUIRED, true],
            '403' => [403, [], ProviderError::KIND_AUTH, false],
            '429' => [429, [], ProviderError::KIND_RATE_LIMIT, false],
            'insufficient quota' => [429, ['error' => ['code' => 'insufficient_quota']], ProviderError::KIND_RATE_LIMIT, false],
            'plan limit code wins over status' => [403, ['error' => ['code' => 'subscription_sharing_usage_limit_exceeded']], ProviderError::KIND_PLAN_LIMIT, true],
            '413' => [413, [], ProviderError::KIND_CONTEXT_TOO_LONG, false],
            '400 context text' => [400, ['error' => ['message' => "This model's maximum context length is 128000 tokens"]], ProviderError::KIND_CONTEXT_TOO_LONG, false],
            '400 other' => [400, ['error' => ['message' => 'bad field']], ProviderError::KIND_BAD_REQUEST, false],
            '404' => [404, ['error' => 'model not found'], ProviderError::KIND_BAD_REQUEST, false],
            '500' => [500, [], ProviderError::KIND_UNAVAILABLE, false],
            '529' => [529, [], ProviderError::KIND_UNAVAILABLE, false],
            '408' => [408, [], ProviderError::KIND_UNAVAILABLE, false],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('cases')]
    public function test_maps_status_and_body_to_a_kind(int $status, array $body, string $kind, bool $oauth): void
    {
        Http::fake(['x.test/*' => Http::response($body, $status)]);
        $response = Http::get('https://x.test/a');
        $this->assertInstanceOf(ClientResponse::class, $response);

        $error = (new ProviderErrorMapper())->fromResponse($response, $oauth);

        $this->assertSame($kind, $error->kind);
    }

    public function test_the_provider_message_never_ends_up_in_the_exception(): void
    {
        $error = (new ProviderErrorMapper())->fromPayload(['error' => ['code' => 'x', 'message' => 'secret prompt text']], 400);

        $this->assertStringNotContainsString('secret prompt text', $error->getMessage());
    }

    public function test_every_kind_has_a_translated_user_message(): void
    {
        foreach ([ProviderError::KIND_AUTH, ProviderError::KIND_RATE_LIMIT, ProviderError::KIND_PLAN_LIMIT, ProviderError::KIND_CONTEXT_TOO_LONG, ProviderError::KIND_BAD_REQUEST, ProviderError::KIND_UNAVAILABLE, ProviderError::KIND_REAUTH_REQUIRED] as $kind) {
            $message = (new ProviderError($kind))->userMessage();
            $this->assertStringNotContainsString('minepilot::', $message);
        }
    }
}
