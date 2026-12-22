<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use MinePilot\Connections\OAuth\OAuthCredentials;
use MinePilot\Connections\OAuth\OAuthFailure;
use MinePilot\Connections\OAuth\OAuthTokenClient;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;
use MinePilot\Support\CacheKeys;
use MinePilot\Support\Clock;

/**
 * Keeps the access token of a ChatGPT plan connection fresh (plan section 7a).
 *
 * The refresh token rotates, so every refresh runs under Cache::lock and re-reads the stored
 * credentials first: parallel jobs then perform one HTTP call and share the result. Never logs tokens.
 */
final class TokenRefresher
{
    /** Refresh when the access token expires in less than this many seconds (5 minutes). */
    public const REFRESH_MARGIN_SECONDS = 300;

    /** How long the lock may be held, and how long a waiting job waits for it. */
    private const LOCK_SECONDS = 30;
    private const LOCK_WAIT_SECONDS = 20;

    public function __construct(private readonly OAuthTokenClient $client, private readonly Clock $clock)
    {
    }

    /**
     * A usable access token, refreshed first when it is about to expire.
     *
     * @throws ProviderError reauth_required when the sign-in has expired, unavailable on network trouble
     */
    public function accessToken(AiConnection $connection): string
    {
        $credentials = OAuthCredentials::fromConnection($connection);
        $this->assertUsable($credentials);

        if (! $credentials->isExpiring($this->clock->timestamp(), self::REFRESH_MARGIN_SECONDS)) {
            return $credentials->accessToken;
        }

        return $this->refreshLocked($connection)->accessToken;
    }

    /** @throws ProviderError */
    private function refreshLocked(AiConnection $connection): OAuthCredentials
    {
        try {
            return Cache::lock(CacheKeys::tokenRefresh((int) $connection->id), self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, fn (): OAuthCredentials => $this->refreshIfStillNeeded($connection));
        } catch (LockTimeoutException) {
            throw new ProviderError(ProviderError::KIND_UNAVAILABLE, 'Token refresh is busy');
        }
    }

    private function refreshIfStillNeeded(AiConnection $connection): OAuthCredentials
    {
        $connection->refresh(); // another job may have rotated the tokens while this one waited for the lock
        $credentials = OAuthCredentials::fromConnection($connection);
        $this->assertUsable($credentials);

        if (! $credentials->isExpiring($this->clock->timestamp(), self::REFRESH_MARGIN_SECONDS)) {
            return $credentials;
        }

        try {
            $tokens = $this->client->refresh($credentials->clientId, $credentials->refreshToken);
        } catch (OAuthFailure $failure) {
            throw $this->handleFailure($connection, $credentials, $failure);
        }

        // The new access token, refresh token and expiry are saved together in one write.
        $updated = $credentials->withTokens($tokens, $this->clock->timestamp());
        $connection->forceFill(['credentials' => $updated->toArray()])->save();

        return $updated;
    }

    private function handleFailure(AiConnection $connection, OAuthCredentials $credentials, OAuthFailure $failure): ProviderError
    {
        if ($failure->reason === OAuthFailure::REASON_REFRESH_REJECTED) {
            $connection->forceFill(['credentials' => $credentials->markedForReauth()->toArray()])->save();

            return new ProviderError(ProviderError::KIND_REAUTH_REQUIRED, 'Refresh token rejected');
        }

        // Network or server trouble keeps the credentials (OpenAI: never erase them for temporary failures).
        return new ProviderError(
            $failure->reason === OAuthFailure::REASON_UNAVAILABLE ? ProviderError::KIND_UNAVAILABLE : ProviderError::KIND_AUTH,
            'Token refresh failed: '.$failure->reason,
        );
    }

    private function assertUsable(OAuthCredentials $credentials): void
    {
        if ($credentials->needsReauth || $credentials->refreshToken === '') {
            throw new ProviderError(ProviderError::KIND_REAUTH_REQUIRED, 'Sign-in expired');
        }
    }
}
