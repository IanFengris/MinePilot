<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Connections;

use MinePilot\Connections\OAuth\PkcePair;
use MinePilot\Tests\TestCase;

final class PkcePairTest extends TestCase
{
    public function test_pkce_challenge_matches_the_rfc_7636_example(): void
    {
        $pair = PkcePair::fromVerifier('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk');

        $this->assertSame('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', $pair->challenge);
    }

    public function test_generated_pairs_are_valid_unique_and_unpadded(): void
    {
        $a = PkcePair::generate();
        $b = PkcePair::generate();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43,128}$/', $a->verifier);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $a->challenge);
        $this->assertNotSame($a->verifier, $b->verifier);
        $this->assertSame(PkcePair::fromVerifier($a->verifier)->challenge, $a->challenge);
    }
}
