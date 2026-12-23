<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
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
    public function __construct(
        private readonly HostIdProvider $hosts,
        private readonly OAuthTokenClient $client,
        private readonly OpenIdDiscovery $discovery,
        private readonly IdTokenVerifier $verifier,
        private readonly CredentialImporter $importer,
        private readonly Clock $clock,
    ) {
    }

    public function start(User $user): string
    {
        $this->assertEnabled();
        $pkce = PkcePair::generate();
        $bytes = (int) config('minepilot.oauth_random_bytes');
        $pending = new PendingSignIn($pkce->verifier, bin2hex(random_bytes($bytes)), bin2hex(random_bytes($bytes)), $this->hosts->hostIdFor($user));

        Cache::put(CacheKeys::oauthPending($user->id), Crypt::encrypt($pending->toArray()), (int) config('minepilot.oauth_pending_ttl_seconds'));

        return ChatGptEndpoints::AUTHORIZE.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => ChatGptEndpoints::DYNAMIC_CLIENT_ID,
            'agent_name_hint' => ChatGptEndpoints::AGENT_NAME,
            'ext_agent_host_id' => $pending->hostId,
            'redirect_uri' => ChatGptEndpoints::REDIRECT_URI,
            'scope' => ChatGptEndpoints::SCOPES,
            'resource' => ChatGptEndpoints::RESOURCE,
            'code_challenge' => $pkce->challenge,
            'code_challenge_method' => 'S256',
            'state' => $pending->state,
            'nonce' => $pending->nonce,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function completeFromPastedUrl(User $user, string $pastedUrl): AiConnection
    {
        $this->assertEnabled();
        $params = $this->callbackParameters($pastedUrl);
        $pending = $this->takePending($user, (string) ($params['state'] ?? ''));

        if (($params['error'] ?? '') !== '') {
            throw new OAuthFailure(OAuthFailure::REASON_ACCESS_DENIED);
        }
        $clientId = (string) ($params['client_id'] ?? '');
        if ($clientId === '' || $clientId === ChatGptEndpoints::DYNAMIC_CLIENT_ID || ($params['code'] ?? '') === '') {
            throw new OAuthFailure(OAuthFailure::REASON_CLIENT_ID_MISSING);
        }

        $tokens = $this->client->exchangeCode($clientId, (string) $params['code'], $pending->verifier);
        $scopes = $this->grantedScopes($tokens, $params['scope'] ?? '');
        $identity = $this->verifier->verify((string) $tokens->idToken, $this->discovery->jwks(), $clientId, $pending->nonce);

        return $this->save($user, new OAuthCredentials(
            $clientId,
            $tokens->accessToken,
            (string) $tokens->refreshToken,
            $tokens->idToken,
            $this->clock->timestamp() + $tokens->expiresIn,
            $identity->email,
            $identity->subject,
            $scopes,
            $pending->hostId,
        ));
    }

    public function importCredentials(User $user, array $credentials): AiConnection
    {
        $this->assertEnabled();

        return $this->save($user, $this->importer->import($user, $credentials));
    }

    /**
     * Checks the state, then consumes the pending sign-in atomically (Cache::pull): a double submit
     * gets "no pending" instead of using one authorization code twice. A wrong state keeps the entry
     * so the user can paste the right address.
     */
    private function takePending(User $user, string $state): PendingSignIn
    {
        $peek = PendingSignIn::fromCache(Cache::get(CacheKeys::oauthPending($user->id)));
        if ($peek === null) {
            throw new OAuthFailure(OAuthFailure::REASON_NO_PENDING);
        }
        if (! hash_equals($peek->state, $state)) {
            throw new OAuthFailure(OAuthFailure::REASON_STATE_MISMATCH);
        }

        return PendingSignIn::fromCache(Cache::pull(CacheKeys::oauthPending($user->id)))
            ?? throw new OAuthFailure(OAuthFailure::REASON_NO_PENDING);
    }

    /**
     * An ID token alone does not allow plan usage: the plan scope, a refresh token and an ID token are required.
     *
     * @return list<string>
     */
    private function grantedScopes(TokenSet $tokens, string $scopeParameter): array
    {
        $scopes = $tokens->scopes !== [] ? $tokens->scopes : TokenSet::splitScopes($scopeParameter);
        if (! in_array(ChatGptEndpoints::SCOPE_TOKEN_USE, $scopes, true) || $tokens->refreshToken === null || $tokens->idToken === null) {
            throw new OAuthFailure(OAuthFailure::REASON_SCOPE_MISSING);
        }

        return $scopes;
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
        $connection->forceFill(['auth_type' => AuthType::OAuth, 'credentials' => $credentials->toArray()]);
        // Becomes the default only when the user has none, as in ConnectionService::connectWithApiKey.
        $connection->is_default = (bool) $connection->is_default
            || ! AiConnection::query()->where('user_id', $user->id)->where('is_default', true)->exists();
        $connection->save();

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
