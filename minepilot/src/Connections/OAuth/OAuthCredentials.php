<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use MinePilot\Models\AiConnection;

/**
 * The OAuth credentials stored (encrypted) in AiConnection::$credentials for a ChatGPT plan
 * connection. One record per issued client id; tokens of different registrations are never mixed.
 * Holds secrets: never log, serialize to the browser or put it in an exception message.
 */
final readonly class OAuthCredentials
{
    /** Credentials key that marks an expired sign-in. The only definition: TokenRefresher and ConnectionCard use it. */
    public const KEY_NEEDS_REAUTH = 'needs_reauth';

    /** @param list<string> $scopes */
    public function __construct(
        public string $clientId,
        public string $accessToken,
        public string $refreshToken,
        public ?string $idToken,
        public int $expiresAt,
        public ?string $email,
        public ?string $subject,
        public array $scopes,
        public string $hostId,
        public bool $needsReauth = false,
    ) {
    }

    public static function fromConnection(AiConnection $connection): self
    {
        $data = $connection->credentials;

        return new self(
            (string) ($data['client_id'] ?? ''),
            (string) ($data['access_token'] ?? ''),
            (string) ($data['refresh_token'] ?? ''),
            isset($data['id_token']) ? (string) $data['id_token'] : null,
            (int) ($data['expires_at'] ?? 0),
            isset($data['email']) ? (string) $data['email'] : null,
            isset($data['subject']) ? (string) $data['subject'] : null,
            array_values(array_map('strval', (array) ($data['scopes'] ?? []))),
            (string) ($data['host_id'] ?? ''),
            self::flagged($data),
        );
    }

    /** @param array<string, mixed> $data raw credentials of a connection */
    public static function flagged(array $data): bool
    {
        return (bool) ($data[self::KEY_NEEDS_REAUTH] ?? false);
    }

    /** True when the access token expires within $marginSeconds of $now. */
    public function isExpiring(int $now, int $marginSeconds): bool
    {
        return $this->expiresAt - $marginSeconds <= $now;
    }

    /** Applies a refresh response. The refresh token rotates, so the new one replaces the old together with the access token. */
    public function withTokens(TokenSet $tokens, int $now): self
    {
        return new self(
            $this->clientId,
            $tokens->accessToken,
            $tokens->refreshToken ?? $this->refreshToken,
            $tokens->idToken ?? $this->idToken,
            $now + $tokens->expiresIn,
            $this->email,
            $this->subject,
            $tokens->scopes !== [] ? $tokens->scopes : $this->scopes,
            $this->hostId,
            false,
        );
    }

    /** The refresh token is dead; the user has to sign in again. */
    public function markedForReauth(): self
    {
        return new self(
            $this->clientId,
            $this->accessToken,
            $this->refreshToken,
            $this->idToken,
            $this->expiresAt,
            $this->email,
            $this->subject,
            $this->scopes,
            $this->hostId,
            true,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'client_id' => $this->clientId,
            'access_token' => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'id_token' => $this->idToken,
            'expires_at' => $this->expiresAt,
            'email' => $this->email,
            'subject' => $this->subject,
            'scopes' => $this->scopes,
            'host_id' => $this->hostId,
            self::KEY_NEEDS_REAUTH => $this->needsReauth,
        ];
    }
}
