<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** The data of one started sign-in, kept server side (cache) until the user pastes the address back. */
final readonly class PendingSignIn
{
    public function __construct(
        public string $verifier,
        public string $state,
        public string $nonce,
        public string $hostId,
    ) {
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return ['verifier' => $this->verifier, 'state' => $this->state, 'nonce' => $this->nonce, 'host_id' => $this->hostId];
    }

    public static function fromCache(mixed $data): ?self
    {
        try {
            $data = is_string($data) ? Crypt::decrypt($data) : null;
        } catch (DecryptException) {
            $data = null;
        }
        if (! is_array($data)) {
            return null;
        }

        return new self((string) ($data['verifier'] ?? ''), (string) ($data['state'] ?? ''), (string) ($data['nonce'] ?? ''), (string) ($data['host_id'] ?? ''));
    }
}
