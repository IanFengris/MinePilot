<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Connections;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use MinePilot\Connections\OAuth\ChatGptEndpoints;
use MinePilot\Connections\OAuth\ChatGptPlanConnector;
use MinePilot\Connections\OAuth\OAuthFailure;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;
use MinePilot\Support\CacheKeys;
use MinePilot\Tests\FeatureTestCase;
use OpenSSLAsymmetricKey;

final class ChatGptPlanConnectorTest extends FeatureTestCase
{
    use SignsIdTokens;

    private const TOKEN_URL = 'auth.openai.com/api/accounts/oauth/token';
    private const REVOKE_URL = 'auth.openai.com/api/accounts/oauth/revoke';

    private User $user;
    private OpenSSLAsymmetricKey $key;

    /** @var array<string, string> parameters of the last sign-in URL that pastedAddress() created */
    private array $lastParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('minepilot.chatgpt_plan_login', true);
        $this->user = User::factory()->create();
        $this->key = $this->newKey();
    }

    private function connector(): ChatGptPlanConnector
    {
        return $this->app->make(ChatGptPlanConnector::class);
    }

    /** @return array<string, string> the query parameters of the sign-in URL */
    private function authorizeParams(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        return $params;
    }

    /** Starts a sign-in and returns the pasted address a browser would show after approval. */
    private function pastedAddress(array $override = [], bool $withSuccessfulExchange = true, array|Closure|null $tokenBody = null): string
    {
        $params = $this->authorizeParams($this->connector()->start($this->user));
        $this->lastParams = $params;
        $pending = Crypt::decrypt(Cache::get(CacheKeys::oauthPending($this->user->id)));
        $idToken = $this->idToken($this->key, ['nonce' => $pending['nonce']]);
        $tokenBody = $tokenBody instanceof Closure ? $tokenBody($pending) : $tokenBody;

        if ($withSuccessfulExchange) {
            Http::fake([
                self::TOKEN_URL => Http::response($tokenBody ?? [
                    'access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'id_token' => $idToken, 'expires_in' => 3600,
                    'scope' => 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct',
                ]),
                'auth.openai.com/.well-known/openid-configuration' => Http::response([
                    'jwks_uri' => 'https://auth.openai.com/.well-known/jwks.json',
                    'revocation_endpoint' => 'https://auth.openai.com/api/accounts/oauth/revoke',
                ]),
                'auth.openai.com/.well-known/jwks.json' => Http::response($this->jwks($this->key)),
                self::REVOKE_URL => Http::response('', 200),
            ]);
        }

        return 'http://127.0.0.1:1455/auth/callback?'.http_build_query(array_merge(
            ['code' => 'auth-code-1', 'state' => $params['state'], 'client_id' => 'oaiapp_issued'],
            $override,
        ));
    }

    public function test_authorize_url_has_every_required_parameter_and_uses_127_0_0_1(): void
    {
        $url = $this->connector()->start($this->user);
        $params = $this->authorizeParams($url);

        $this->assertStringStartsWith('https://auth.openai.com/api/accounts/authorize?', $url);
        $this->assertSame('code', $params['response_type']);
        $this->assertSame('dynamic_agent_client', $params['client_id']);
        $this->assertSame('MinePilot', $params['agent_name_hint']);
        $this->assertSame('http://127.0.0.1:1455/auth/callback', $params['redirect_uri']);
        $this->assertSame('openid profile email offline_access resource.invoke chatgpt.tokens.use.direct', $params['scope']);
        $this->assertSame('https://api.openai.com/v1', $params['resource']);
        $this->assertSame('S256', $params['code_challenge_method']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $params['code_challenge']);
        $this->assertMatchesRegularExpression('/^urn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $params['ext_agent_host_id']);
        $this->assertNotEmpty($params['state']);
        $this->assertNotEmpty($params['nonce']);
        $this->assertStringNotContainsString('localhost', $url);
    }

    public function test_host_id_is_stable_per_user_and_differs_between_users(): void
    {
        $other = User::factory()->create();
        $first = $this->authorizeParams($this->connector()->start($this->user))['ext_agent_host_id'];
        $again = $this->authorizeParams($this->connector()->start($this->user))['ext_agent_host_id'];
        $otherId = $this->authorizeParams($this->connector()->start($other))['ext_agent_host_id'];

        $this->assertSame($first, $again);
        $this->assertNotSame($first, $otherId);
    }

    public function test_completes_the_paste_back_and_stores_the_issued_client_id(): void
    {
        $address = $this->pastedAddress();
        $pending = Crypt::decrypt(Cache::get(CacheKeys::oauthPending($this->user->id)));

        $connection = $this->connector()->completeFromPastedUrl($this->user, $address);

        $this->assertSame([ProviderType::ChatGptPlan, AuthType::OAuth, $this->user->id], [$connection->provider, $connection->auth_type, $connection->user_id]);
        $this->assertSame('oaiapp_issued', $connection->credentials['client_id']);
        $this->assertSame('access-1', $connection->credentials['access_token']);
        $this->assertSame('me@example.com', $connection->credentials['email']);
        $this->assertNull(Cache::get(CacheKeys::oauthPending($this->user->id)));

        $form = collect(Http::recorded())->map(fn ($pair) => $pair[0])->first(fn ($r) => str_contains($r->url(), 'oauth/token'))->data();
        $this->assertSame('authorization_code', $form['grant_type']);
        $this->assertSame('oaiapp_issued', $form['client_id']); // the issued id, never an other app's
        $this->assertSame('auth-code-1', $form['code']);
        $this->assertSame('http://127.0.0.1:1455/auth/callback', $form['redirect_uri']);
        $this->assertSame('https://api.openai.com/v1', $form['resource']);
        $this->assertSame($this->lastParams['code_challenge'], rtrim(strtr(base64_encode(hash('sha256', $form['code_verifier'], true)), '+/', '-_'), '='));
        $this->assertSame($pending['verifier'], $form['code_verifier']);
    }

    public function test_rejects_a_wrong_state_and_keeps_the_pending_sign_in(): void
    {
        $address = $this->pastedAddress(['state' => 'attacker-state']);

        try {
            $this->connector()->completeFromPastedUrl($this->user, $address);
            $this->fail('A wrong state must be rejected.');
        } catch (OAuthFailure $e) {
            $this->assertSame(OAuthFailure::REASON_STATE_MISMATCH, $e->reason);
        }
        $this->assertNotNull(Cache::get(CacheKeys::oauthPending($this->user->id)));
        $this->assertSame(0, AiConnection::query()->count());
        Http::assertNothingSent();
    }

    public function test_rejects_an_expired_pending_entry(): void
    {
        $address = $this->pastedAddress();
        Cache::forget(CacheKeys::oauthPending($this->user->id)); // what the 10-minute TTL does

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_NO_PENDING));
        $this->connector()->completeFromPastedUrl($this->user, $address);
    }

    public function test_pending_entry_expires_after_ten_minutes(): void
    {
        $this->connector()->start($this->user);

        $this->travel(11)->minutes();

        $this->assertNull(Cache::get(CacheKeys::oauthPending($this->user->id)));
    }

    public function test_one_users_pending_entry_cannot_be_completed_by_another_user(): void
    {
        $address = $this->pastedAddress();
        $other = User::factory()->create();

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_NO_PENDING));
        $this->connector()->completeFromPastedUrl($other, $address);
    }

    public function test_rejects_a_declined_sign_in_and_an_incomplete_address(): void
    {
        $denied = $this->pastedAddress(['error' => 'access_denied', 'code' => '']);
        try {
            $this->connector()->completeFromPastedUrl($this->user, $denied);
            $this->fail('access_denied must stop the flow.');
        } catch (OAuthFailure $e) {
            $this->assertSame(OAuthFailure::REASON_ACCESS_DENIED, $e->reason);
        }

        $noClient = $this->pastedAddress(['client_id' => 'dynamic_agent_client']);
        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_CLIENT_ID_MISSING));
        $this->connector()->completeFromPastedUrl($this->user, $noClient);
    }

    public function test_rejects_something_that_is_not_an_address_with_a_state(): void
    {
        $this->connector()->start($this->user);

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_INVALID_URL));
        $this->connector()->completeFromPastedUrl($this->user, 'hello world');
    }

    public function test_rejects_an_id_token_with_a_bad_nonce(): void
    {
        $bad = $this->idToken($this->key, ['nonce' => 'not-the-nonce']);
        $address = $this->pastedAddress(tokenBody: ['access_token' => 'a', 'refresh_token' => 'r', 'id_token' => $bad, 'expires_in' => 3600, 'scope' => 'chatgpt.tokens.use.direct']);

        try {
            $this->connector()->completeFromPastedUrl($this->user, $address);
            $this->fail('A bad nonce must be rejected.');
        } catch (OAuthFailure $e) {
            $this->assertSame(OAuthFailure::REASON_ID_TOKEN_INVALID, $e->reason);
        }
        $this->assertSame(0, AiConnection::query()->count());
    }

    public function test_rejects_an_id_token_with_a_bad_signature(): void
    {
        $forge = fn (array $pending): array => [
            'access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 3600, 'scope' => 'chatgpt.tokens.use.direct',
            'id_token' => $this->idToken($this->newKey(), ['nonce' => $pending['nonce']]), // signed by someone else
        ];
        $address = $this->pastedAddress(tokenBody: $forge);

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_ID_TOKEN_INVALID));
        $this->connector()->completeFromPastedUrl($this->user, $address);
    }

    public function test_requires_the_plan_usage_scope(): void
    {
        $address = $this->pastedAddress(tokenBody: ['access_token' => 'a', 'refresh_token' => 'r', 'id_token' => 'x', 'expires_in' => 3600, 'scope' => 'openid profile']);

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_SCOPE_MISSING));
        $this->connector()->completeFromPastedUrl($this->user, $address);
    }

    public function test_sign_in_can_be_turned_off_by_the_admin(): void
    {
        config()->set('minepilot.chatgpt_plan_login', false);

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_DISABLED));
        $this->connector()->start($this->user);
    }

    /** @param array<string, mixed>|null $tokenBody */
    private function fakeImportEndpoints(?array $tokenBody = null, ?OpenSSLAsymmetricKey $signer = null): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($tokenBody ?? [
                'access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 3600, 'scope' => 'chatgpt.tokens.use.direct',
                'id_token' => $this->idToken($signer ?? $this->key, ['aud' => 'oaiapp_local']),
            ]),
            'auth.openai.com/.well-known/openid-configuration' => Http::response(['jwks_uri' => 'https://auth.openai.com/.well-known/jwks.json']),
            'auth.openai.com/.well-known/jwks.json' => Http::response($this->jwks($this->key)),
        ]);
    }

    public function test_import_credentials_validates_by_refreshing_with_the_given_client_id(): void
    {
        $this->fakeImportEndpoints();

        $connection = $this->connector()->importCredentials($this->user, [
            'client_id' => 'oaiapp_local', 'access_token' => 'old', 'refresh_token' => 'old-refresh', 'id_token' => 'pasted-token-is-ignored',
        ]);

        $this->assertSame('oaiapp_local', $connection->credentials['client_id']);
        $this->assertSame('new-refresh', $connection->credentials['refresh_token']);
        $this->assertSame('me@example.com', $connection->credentials['email']); // from the VERIFIED refreshed id token
        $requests = Http::recorded(); // the keys come first: the refresh uses up the pasted token
        $form = $requests[count($requests) - 1][0]->data();
        $this->assertSame(['refresh_token', 'oaiapp_local', 'old-refresh'], [$form['grant_type'], $form['client_id'], $form['refresh_token']]);
    }

    public function test_import_refuses_an_id_token_that_does_not_verify(): void
    {
        $this->fakeImportEndpoints(signer: $this->newKey()); // signed by someone else

        try {
            $this->connector()->importCredentials($this->user, ['client_id' => 'oaiapp_local', 'access_token' => 'a', 'refresh_token' => 'r']);
            $this->fail('An unverifiable id token must stop the import.');
        } catch (OAuthFailure $e) {
            $this->assertSame(OAuthFailure::REASON_ID_TOKEN_INVALID, $e->reason);
        }
        $this->assertSame(0, AiConnection::query()->count());
    }

    public function test_import_refuses_another_apps_client_id_without_any_http_call(): void
    {
        Http::fake();

        try {
            $this->connector()->importCredentials($this->user, ['client_id' => ChatGptEndpoints::FOREIGN_CLIENT_IDS[0], 'access_token' => 'a', 'refresh_token' => 'r']);
            $this->fail('A foreign client id must be refused.');
        } catch (OAuthFailure $e) {
            $this->assertSame(OAuthFailure::REASON_INVALID_CREDENTIALS, $e->reason);
        }
        Http::assertNothingSent();
    }

    public function test_import_can_be_pinned_to_a_client_id_pattern(): void
    {
        config()->set('minepilot.chatgpt_import_client_id_pattern', '/^oaiapp_[a-z]+$/');
        Http::fake();

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_INVALID_CREDENTIALS));
        $this->connector()->importCredentials($this->user, ['client_id' => 'something-else', 'access_token' => 'a', 'refresh_token' => 'r']);
    }

    public function test_a_second_submit_of_the_same_address_cannot_reuse_the_code(): void
    {
        $address = $this->pastedAddress();
        $this->connector()->completeFromPastedUrl($this->user, $address);

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_NO_PENDING));
        $this->connector()->completeFromPastedUrl($this->user, $address);
    }

    public function test_import_rejects_incomplete_or_dead_credentials(): void
    {
        try {
            $this->connector()->importCredentials($this->user, ['client_id' => 'dynamic_agent_client', 'access_token' => 'a', 'refresh_token' => 'r']);
            $this->fail('The dynamic client id is not an issued id.');
        } catch (OAuthFailure $e) {
            $this->assertSame(OAuthFailure::REASON_INVALID_CREDENTIALS, $e->reason);
        }

        Http::fake([
            self::TOKEN_URL => Http::response(['error' => 'invalid_grant'], 400),
            'auth.openai.com/.well-known/openid-configuration' => Http::response(['jwks_uri' => 'https://auth.openai.com/.well-known/jwks.json']),
            'auth.openai.com/.well-known/jwks.json' => Http::response($this->jwks($this->key)),
        ]);
        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_INVALID_CREDENTIALS));
        $this->connector()->importCredentials($this->user, ['client_id' => 'oaiapp_local', 'access_token' => 'a', 'refresh_token' => 'dead']);
    }

    public function test_the_first_connection_becomes_the_default_and_stays_it_on_reconnect(): void
    {
        $this->fakeImportEndpoints();
        $credentials = ['client_id' => 'oaiapp_local', 'access_token' => 'a', 'refresh_token' => 'r'];

        $this->assertTrue($this->connector()->importCredentials($this->user, $credentials)->is_default);
        $this->assertTrue($this->connector()->importCredentials($this->user, $credentials)->is_default);
    }

    public function test_signing_in_never_takes_the_default_from_another_connection(): void
    {
        $other = AiConnection::factory()->create(['user_id' => $this->user->id, 'provider' => ProviderType::OpenAi, 'is_default' => true]);
        $this->fakeImportEndpoints();

        $connection = $this->connector()->importCredentials($this->user, ['client_id' => 'oaiapp_local', 'access_token' => 'a', 'refresh_token' => 'r']);

        $this->assertFalse((bool) $connection->is_default);
        $this->assertTrue((bool) $other->refresh()->is_default);
    }

    private function storedConnection(): AiConnection
    {
        return AiConnection::factory()->create([
            'user_id' => $this->user->id,
            'provider' => ProviderType::ChatGptPlan,
            'auth_type' => AuthType::OAuth,
            'credentials' => ['client_id' => 'oaiapp_issued', 'access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_at' => time() + 3600],
        ]);
    }

    public function test_disconnect_revokes_the_refresh_token_and_deletes_the_row(): void
    {
        $connection = $this->storedConnection();
        Http::fake([
            'auth.openai.com/.well-known/openid-configuration' => Http::response(['revocation_endpoint' => 'https://auth.openai.com/api/accounts/oauth/revoke']),
            self::REVOKE_URL => Http::response('', 200),
        ]);

        $this->connector()->disconnect($connection);

        $revoke = collect(Http::recorded())->map(fn ($pair) => $pair[0])->first(fn ($r) => str_contains($r->url(), 'oauth/revoke'))->data();
        $this->assertSame(['refresh-1', 'refresh_token', 'oaiapp_issued'], [$revoke['token'], $revoke['token_type_hint'], $revoke['client_id']]);
        $this->assertNull(AiConnection::query()->find($connection->id));
    }

    public function test_disconnect_still_deletes_the_row_when_revoking_fails(): void
    {
        $connection = $this->storedConnection();
        Http::fake(['auth.openai.com/*' => Http::response([], 503)]);

        $this->connector()->disconnect($connection);

        $this->assertNull(AiConnection::query()->find($connection->id));
    }
}
