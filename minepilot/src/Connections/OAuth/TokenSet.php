<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

/** The decoded body of a successful token endpoint response. Holds secrets: never log or serialize it. */
final readonly class TokenSet
{
    /** Access tokens live one hour (token reference); used if the response omits expires_in. */
    private const DEFAULT_EXPIRES_IN = 3600;

    /** @param list<string> $scopes */
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken,
        public ?string $idToken,
        public int $expiresIn,
        public array $scopes,
    ) {
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws OAuthFailure when there is no access token
     */
    public static function fromResponse(array $body): self
    {
        $access = $body['access_token'] ?? null;
        if (! is_string($access) || $access === '') {
            throw new OAuthFailure(OAuthFailure::REASON_EXCHANGE_FAILED);
        }

        return new self(
            $access,
            self::optionalString($body['refresh_token'] ?? null),
            self::optionalString($body['id_token'] ?? null),
            (int) ($body['expires_in'] ?? self::DEFAULT_EXPIRES_IN),
            self::splitScopes($body['scope'] ?? ''),
        );
    }

    /** @return list<string> */
    public static function splitScopes(mixed $scope): array
    {
        return is_string($scope) ? array_values(array_filter(preg_split('/\s+/', trim($scope)) ?: [])) : [];
    }

    private static function optionalString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
