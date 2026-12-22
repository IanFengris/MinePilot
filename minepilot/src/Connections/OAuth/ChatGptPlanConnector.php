<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use MinePilot\Connections\Contracts\OAuthConnector;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;
use MinePilot\Support\CacheKeys;
use MinePilot\Support\Clock;

/**
 * "Sign in with ChatGPT" for one user (plan section 7a): builds the sign-in URL, finishes the
 * paste-back, imports locally created credentials and revokes on disconnect.
 *
 * SECURITY: state, nonce and PKCE are always checked; the client id is the one OpenAI issued for
 * this registration (no other app's id is ever used); tokens are only stored, never logged or shown.
 */
final class ChatGptPlanConnector implements OAuthConnector
{
    /** The pending sign-in (verifier, state, nonce) lives this long. */
    private const PENDING_TTL_SECONDS = 600;
    private const RANDOM_BYTES = 16;

    public function __construct(
        private readonly HostIdProvider $hosts,
        private readonly OAuthTokenClient $client,
        private readonly OpenIdDiscovery $discovery,
        private readonly IdTokenVerifier $verifier,
        private readonly Clock $clock,
    ) {
    }

    public function start(User $user): string
    {
        $this->assertEnabled();
        $pkce = PkcePair::generate();
        $state = bin2hex(random_bytes(self::RANDOM_BYTES));
        $nonce = bin2hex(random_bytes(self::RANDOM_BYTES));
        $hostId = $this->hosts->hostIdFor($user);

        Cache::put(
            CacheKeys::oauthPending($user->id),
            ['verifier' => $pkce->verifier, 'state' => $state, 'nonce' => $nonce, 'host_id' => $hostId],
            self::PENDING_TTL_SECONDS,
        );

        return ChatGptEndpoints::AUTHORIZE.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => ChatGptEndpoints::DYNAMIC_CLIENT_ID,
            'agent_name_hint' => ChatGptEndpoints::AGENT_NAME,
            'ext_agent_host_id' => $hostId,
            'redirect_uri' => ChatGptEndpoints::REDIRECT_URI,
            'scope' => ChatGptEndpoints::SCOPES,
            'resource' => ChatGptEndpoints::RESOURCE,
            'code_challenge' => $pkce->challenge,
            'code_challenge_method' => 'S256',
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function completeFromPastedUrl(User $user, string $pastedUrl): AiConnection
    {
        $this->assertEnabled();
        $params = $this->callbackParameters($pastedUrl);
        $pending = Cache::get(CacheKeys::oauthPending($user->id));
        if (! is_array($pending)) {
            throw new OAuthFailure(OAuthFailure::REASON_NO_PENDING);
        }
        if (! hash_equals((string) $pending['state'], (string) ($params['state'] ?? ''))) {
            throw new OAuthFailure(OAuthFailure::REASON_STATE_MISMATCH); // the pending entry stays so the user can paste again
        }
        Cache::forget(CacheKeys::oauthPending($user->id)); // an authorization code can be used once

        if (($params['error'] ?? '') !== '') {
            throw new OAuthFailure(OAuthFailure::REASON_ACCESS_DENIED);
        }
        $clientId = (string) ($params['client_id'] ?? '');
        if ($clientId === '' || $clientId === ChatGptEndpoints::DYNAMIC_CLIENT_ID || ($params['code'] ?? '') === '') {
            throw new OAuthFailure(OAuthFailure::REASON_CLIENT_ID_MISSING);
        }

        $tokens = $this->client->exchangeCode($clientId, (string) $params['code'], (string) $pending['verifier']);
        $scopes = $tokens->scopes !== [] ? $tokens->scopes : TokenSet::splitScopes($params['scope'] ?? '');
        if (! in_array(ChatGptEndpoints::SCOPE_TOKEN_USE, $scopes, true) || $tokens->refreshToken === null || $tokens->idToken === null) {
            throw new OAuthFailure(OAuthFailure::REASON_SCOPE_MISSING); // an ID token alone does not allow plan usage
        }

        $identity = $this->verifier->verify($tokens->idToken, $this->discovery->jwks(), $clientId, (string) $pending['nonce']);

        return $this->save($user, new OAuthCredentials(
            $clientId, $tokens->accessToken, $tokens->refreshToken, $tokens->idToken,
            $this->clock->timestamp() + $tokens->expiresIn, $identity->email, $identity->subject,
            $scopes, (string) $pending['host_id'],
        ));
    }

    public function importCredentials(User $user, array $credentials): AiConnection
    {
        $this->assertEnabled();
        $clientId = (string) ($credentials['client_id'] ?? '');
        $refresh = (string) ($credentials['refresh_token'] ?? '');
        if ($clientId === '' || $clientId === ChatGptEndpoints::DYNAMIC_CLIENT_ID || $refresh === '' || ($credentials['access_token'] ?? '') === '') {
            throw new OAuthFailure(OAuthFailure::REASON_INVALID_CREDENTIALS);
        }

        // Refreshing proves the pair is valid and gives this server its own rotated tokens, as OpenAI's
        // self-hosted guide intends ("the VM handles later refreshes").
        try {
            $tokens = $this->client->refresh($clientId, $refresh);
        } catch (OAuthFailure) {
            throw new OAuthFailure(OAuthFailure::REASON_INVALID_CREDENTIALS);
        }
        if ($tokens->scopes !== [] && ! in_array(ChatGptEndpoints::SCOPE_TOKEN_USE, $tokens->scopes, true)) {
            throw new OAuthFailure(OAuthFailure::REASON_SCOPE_MISSING);
        }

        $idToken = $tokens->idToken ?? (isset($credentials['id_token']) ? (string) $credentials['id_token'] : null);
        $claims = $idToken === null ? [] : $this->verifier->unverifiedClaims($idToken); // display data only

        return $this->save($user, new OAuthCredentials(
            $clientId, $tokens->accessToken, $tokens->refreshToken ?? $refresh, $idToken,
            $this->clock->timestamp() + $tokens->expiresIn,
            isset($claims['email']) ? (string) $claims['email'] : null,
            isset($claims['sub']) ? (string) $claims['sub'] : null,
            $tokens->scopes, $this->hosts->hostIdFor($user),
        ));
    }

    public function disconnect(AiConnection $connection): void
    {
        $credentials = OAuthCredentials::fromConnection($connection);
        try {
            $this->client->revoke($this->discovery->revocationEndpoint(), $credentials->clientId, $credentials->refreshToken);
        } catch (OAuthFailure $failure) {
            // Best effort: the row is deleted anyway; the user can also remove access in ChatGPT settings.
            Log::channel(config('minepilot.log_channel'))->warning('minepilot.oauth.revoke_failed', [
                'connection_id' => $connection->id,
                'reason' => $failure->reason,
            ]);
        }

        $connection->delete();
    }

    private function save(User $user, OAuthCredentials $credentials): AiConnection
    {
        $connection = AiConnection::query()->firstOrNew(['user_id' => $user->id, 'provider' => ProviderType::ChatGptPlan]);
        $connection->forceFill(['auth_type' => AuthType::OAuth, 'credentials' => $credentials->toArray()])->save();

        return $connection;
    }

    private function assertEnabled(): void
    {
        if (! config('minepilot.chatgpt_plan_login')) {
            throw new OAuthFailure(OAuthFailure::REASON_DISABLED);
        }
    }

    /**
     * Accepts the full pasted address or just its query string.
     *
     * @return array<string, string>
     */
    private function callbackParameters(string $pasted): array
    {
        $pasted = trim($pasted);
        $query = str_contains($pasted, '?') ? substr($pasted, (int) strpos($pasted, '?') + 1) : $pasted;
        $query = explode('#', $query)[0];
        parse_str($query, $params);
        if (! isset($params['state']) || ! is_string($params['state'])) {
            throw new OAuthFailure(OAuthFailure::REASON_INVALID_URL);
        }

        return array_filter($params, 'is_string');
    }
}
