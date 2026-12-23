<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Connections;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use MinePilot\Ai\ProviderFactory;
use MinePilot\Connections\ConnectionCard;
use MinePilot\Connections\ConnectionStatus;
use MinePilot\Connections\OAuth\OAuthCredentials;
use MinePilot\Connections\TokenRefresher;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;
use MinePilot\Tests\FeatureTestCase;

final class TokenRefresherTest extends FeatureTestCase
{
    private const TOKEN_URL = 'auth.openai.com/api/accounts/oauth/token';

    private function connection(int $expiresInSeconds): AiConnection
    {
        return AiConnection::factory()->create([
            'provider' => ProviderType::ChatGptPlan,
            'auth_type' => AuthType::OAuth,
            'credentials' => [
                'client_id' => 'oaiapp_issued', 'access_token' => 'access-old', 'refresh_token' => 'refresh-old',
                'expires_at' => time() + $expiresInSeconds, 'scopes' => ['chatgpt.tokens.use.direct'], 'host_id' => 'urn:uuid:x',
            ],
        ]);
    }

    private function refresher(): TokenRefresher
    {
        return $this->app->make(TokenRefresher::class);
    }

    private function fakeRefresh(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => 'access-new', 'refresh_token' => 'refresh-new', 'expires_in' => 3600, 'scope' => 'openid chatgpt.tokens.use.direct'])]);
    }

    public function test_a_fresh_token_is_used_without_any_http_call(): void
    {
        Http::fake();

        $token = $this->refresher()->accessToken($this->connection(3600));

        $this->assertSame('access-old', $token);
        Http::assertNothingSent();
    }

    public function test_refresh_uses_the_issued_client_id_and_saves_the_rotated_tokens_together(): void
    {
        $this->fakeRefresh();
        $connection = $this->connection(60); // inside the 5-minute margin

        $token = $this->refresher()->accessToken($connection);

        $this->assertSame('access-new', $token);
        $form = Http::recorded()[0][0]->data();
        $this->assertSame('refresh_token', $form['grant_type']);
        $this->assertSame('oaiapp_issued', $form['client_id']);
        $this->assertSame('refresh-old', $form['refresh_token']);
        $this->assertSame('https://api.openai.com/v1', $form['resource']);
        $this->assertArrayNotHasKey('scope', $form);

        $saved = AiConnection::query()->findOrFail($connection->id)->credentials;
        $this->assertSame(['access-new', 'refresh-new'], [$saved['access_token'], $saved['refresh_token']]);
        $this->assertGreaterThan(time() + 3000, $saved['expires_at']);
        $this->assertSame('oaiapp_issued', $saved['client_id']);
    }

    public function test_two_parallel_refreshes_make_one_http_call(): void
    {
        $this->fakeRefresh();
        $stored = $this->connection(60);
        // Two jobs loaded the same stale row before either refreshed.
        $jobA = AiConnection::query()->findOrFail($stored->id);
        $jobB = AiConnection::query()->findOrFail($stored->id);

        $tokenA = $this->refresher()->accessToken($jobA);
        $tokenB = $this->refresher()->accessToken($jobB);

        $this->assertSame(['access-new', 'access-new'], [$tokenA, $tokenB]);
        Http::assertSentCount(1);
    }

    public function test_a_rejected_refresh_token_marks_the_connection_for_reauth_and_stops_calling_openai(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_grant'], 400)]);
        $connection = $this->connection(60);

        try {
            $this->refresher()->accessToken($connection);
            $this->fail('A dead refresh token must raise reauth_required.');
        } catch (ProviderError $e) {
            $this->assertSame(ProviderError::KIND_REAUTH_REQUIRED, $e->kind);
        }
        $this->assertTrue(AiConnection::query()->findOrFail($connection->id)->credentials['needs_reauth']);

        try {
            $this->refresher()->accessToken(AiConnection::query()->findOrFail($connection->id));
            $this->fail('Still needs a new sign-in.');
        } catch (ProviderError $e) {
            $this->assertSame(ProviderError::KIND_REAUTH_REQUIRED, $e->kind);
        }
        Http::assertSentCount(1);
    }

    public function test_network_trouble_keeps_the_credentials(): void
    {
        Http::fake([self::TOKEN_URL => fn () => throw new ConnectionException('down')]);
        $connection = $this->connection(60);

        try {
            $this->refresher()->accessToken($connection);
            $this->fail('Expected unavailable.');
        } catch (ProviderError $e) {
            $this->assertSame(ProviderError::KIND_UNAVAILABLE, $e->kind);
        }

        $saved = AiConnection::query()->findOrFail($connection->id)->credentials;
        $this->assertSame('refresh-old', $saved['refresh_token']);
        $this->assertFalse((bool) ($saved['needs_reauth'] ?? false));
    }

    public function test_invalid_client_also_marks_the_connection_for_reauth(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_client'], 401)]);
        $connection = $this->connection(60);

        try {
            $this->refresher()->accessToken($connection);
            $this->fail('A vanished registration needs a new sign-in.');
        } catch (ProviderError) {
            // the kind is auth; the stored flag is what matters
        }

        $this->assertTrue(AiConnection::query()->findOrFail($connection->id)->credentials[OAuthCredentials::KEY_NEEDS_REAUTH]);
    }

    public function test_a_401_from_the_chat_endpoint_is_written_back_so_the_card_shows_it(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'bad token']], 401)]);
        $connection = $this->connection(3600);

        $adapter = $this->app->make(ProviderFactory::class)->for($connection);
        $this->assertFalse($adapter->testConnection()->ok);

        $saved = AiConnection::query()->findOrFail($connection->id);
        $this->assertTrue($saved->credentials[OAuthCredentials::KEY_NEEDS_REAUTH]);
        $this->assertSame(ConnectionStatus::Error, ConnectionCard::fromConnection(ProviderType::ChatGptPlan, $saved)->status);
        $this->assertSame('refresh-old', $saved->credentials['refresh_token']); // nothing else was changed
    }

    public function test_the_default_config_keeps_the_lock_longer_than_the_token_timeout(): void
    {
        $this->assertGreaterThan(0, (int) config('minepilot.oauth_refresh_lock_buffer_seconds')); // lock = timeout + buffer
        $this->assertLessThan((int) config('minepilot.ai_timeout_seconds'), (int) config('minepilot.oauth_timeout_seconds'));
    }
}
