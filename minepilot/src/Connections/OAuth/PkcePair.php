<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

/** A PKCE code verifier and its S256 challenge (RFC 7636). Created per sign-in attempt, never reused. */
final readonly class PkcePair
{
    /** 32 random bytes give a 43-character verifier, the minimum RFC 7636 allows. */
    private const VERIFIER_BYTES = 32;

    public function __construct(public string $verifier, public string $challenge)
    {
    }

    public static function generate(): self
    {
        return self::fromVerifier(self::base64Url(random_bytes(self::VERIFIER_BYTES)));
    }

    public static function fromVerifier(string $verifier): self
    {
        return new self($verifier, self::base64Url(hash('sha256', $verifier, true)));
    }

    /** base64url without padding. */
    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
