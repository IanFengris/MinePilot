<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Connections;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use RuntimeException;

/** Creates RSA keys, a matching JWKS and signed ID tokens, like OpenAI's auth server would. */
trait SignsIdTokens
{
    protected function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        return $key ?: throw new RuntimeException('openssl could not create a test key');
    }

    /** @return array<string, mixed> */
    protected function jwks(OpenSSLAsymmetricKey $key, string $kid = 'k1'): array
    {
        $rsa = openssl_pkey_get_details($key)['rsa'];

        return ['keys' => [[
            'kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $kid,
            'n' => $this->base64Url($rsa['n']), 'e' => $this->base64Url($rsa['e']),
        ]]];
    }

    /** @param array<string, mixed> $claims overrides of the default valid claims */
    protected function idToken(OpenSSLAsymmetricKey $key, array $claims = [], string $kid = 'k1'): string
    {
        openssl_pkey_export($key, $pem);

        return JWT::encode(array_merge([
            'iss' => 'https://auth.openai.com', 'aud' => 'oaiapp_issued', 'sub' => 'sub-1',
            'email' => 'me@example.com', 'nonce' => 'nonce-1', 'iat' => time(), 'exp' => time() + 3600,
        ], $claims), $pem, 'RS256', $kid);
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
