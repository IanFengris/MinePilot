<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Throwable;

/**
 * Validates the ID token of a sign-in: signature (against OpenAI's JWKS), issuer, audience (the
 * issued client id), expiry and the nonce of this attempt. Uses firebase/php-jwt because Pelican's
 * lcobucci/jwt has no JWKS support. Never logs the token.
 */
final class IdTokenVerifier
{
    /** Only RS256 is accepted; the key set is parsed with this algorithm so "alg" cannot be downgraded. */
    private const ALGORITHM = 'RS256';

    /** A token issued "now" must not fail because the panel's clock is a little slow. */
    private const CLOCK_LEEWAY_SECONDS = 30;

    /**
     * @param  array<string, mixed>  $jwks  decoded JWKS document ({"keys": [...]})
     *
     * @throws OAuthFailure REASON_ID_TOKEN_INVALID on any problem
     */
    public function verify(string $idToken, array $jwks, string $clientId, string $nonce): VerifiedIdentity
    {
        return $this->check($idToken, $jwks, $clientId, $nonce);
    }

    /**
     * Same checks without a nonce, for tokens that were not requested by this server (Import credentials,
     * where the token comes from a refresh response). Signature, issuer, audience and expiry still apply.
     *
     * @param  array<string, mixed>  $jwks
     *
     * @throws OAuthFailure REASON_ID_TOKEN_INVALID on any problem
     */
    public function verifyWithoutNonce(string $idToken, array $jwks, string $clientId): VerifiedIdentity
    {
        return $this->check($idToken, $jwks, $clientId, null);
    }

    /** @param array<string, mixed> $jwks */
    private function check(string $idToken, array $jwks, string $clientId, ?string $nonce): VerifiedIdentity
    {
        $leeway = JWT::$leeway;
        JWT::$leeway = self::CLOCK_LEEWAY_SECONDS;
        try {
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($jwks, self::ALGORITHM)); // checks signature, exp and nbf
        } catch (Throwable) { // any library error (bad signature, expired, malformed, unknown key) means "invalid"
            throw new OAuthFailure(OAuthFailure::REASON_ID_TOKEN_INVALID);
        } finally {
            JWT::$leeway = $leeway;
        }

        $audience = (array) ($claims['aud'] ?? []);
        $subject = $claims['sub'] ?? '';
        $valid = ($claims['iss'] ?? null) === ChatGptEndpoints::ISSUER
            && in_array($clientId, $audience, true)
            && ($nonce === null || ($nonce !== '' && hash_equals($nonce, (string) ($claims['nonce'] ?? ''))))
            && is_string($subject) && $subject !== '';
        if (! $valid) {
            throw new OAuthFailure(OAuthFailure::REASON_ID_TOKEN_INVALID);
        }

        return new VerifiedIdentity($subject, isset($claims['email']) ? (string) $claims['email'] : null);
    }

    /**
     * Reads the claims WITHOUT verifying anything. Not used for stored data any more (Import verifies
     * the token); never use it to make a trust decision.
     *
     * @return array<string, mixed>
     */
    public function unverifiedClaims(string $jwt): array
    {
        $payload = explode('.', $jwt)[1] ?? '';
        $json = base64_decode(strtr($payload, '-_', '+/'), false);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) ? $claims : [];
    }
}
