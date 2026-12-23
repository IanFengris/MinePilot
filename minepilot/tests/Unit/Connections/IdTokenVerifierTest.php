<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Connections;

use MinePilot\Connections\OAuth\IdTokenVerifier;
use MinePilot\Connections\OAuth\OAuthFailure;
use MinePilot\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class IdTokenVerifierTest extends TestCase
{
    use SignsIdTokens;

    public function test_accepts_a_correct_id_token(): void
    {
        $key = $this->newKey();

        $identity = (new IdTokenVerifier())->verify($this->idToken($key), $this->jwks($key), 'oaiapp_issued', 'nonce-1');

        $this->assertSame(['sub-1', 'me@example.com'], [$identity->subject, $identity->email]);
    }

    public function test_accepts_a_token_from_a_slightly_faster_clock(): void
    {
        $key = $this->newKey();

        $this->assertSame('sub-1', (new IdTokenVerifier())->verify($this->idToken($key, ['iat' => time() + 10]), $this->jwks($key), 'oaiapp_issued', 'nonce-1')->subject);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function badClaims(): array
    {
        return [
            'wrong nonce' => [['nonce' => 'other']],
            'wrong audience' => [['aud' => 'oaiapp_someone_else']],
            'wrong issuer' => [['iss' => 'https://evil.example']],
            'expired' => [['exp' => time() - 60]],
            'no subject' => [['sub' => '']],
        ];
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('badClaims')]
    public function test_rejects_bad_claims(array $claims): void
    {
        $key = $this->newKey();

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_ID_TOKEN_INVALID));
        (new IdTokenVerifier())->verify($this->idToken($key, $claims), $this->jwks($key), 'oaiapp_issued', 'nonce-1');
    }

    public function test_rejects_a_token_signed_with_another_key(): void
    {
        $real = $this->newKey();
        $attacker = $this->newKey();

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_ID_TOKEN_INVALID));
        (new IdTokenVerifier())->verify($this->idToken($attacker), $this->jwks($real), 'oaiapp_issued', 'nonce-1');
    }

    public function test_rejects_garbage(): void
    {
        $key = $this->newKey();

        $this->expectExceptionObject(new OAuthFailure(OAuthFailure::REASON_ID_TOKEN_INVALID));
        (new IdTokenVerifier())->verify('not.a.jwt', $this->jwks($key), 'oaiapp_issued', 'nonce-1');
    }
}
