<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use App\Models\User;
use MinePilot\Support\Clock;

/**
 * "Import credentials" (fallback for the paste-back flow): validates credentials from a sign-in the
 * user ran on their own computer and turns them into this server's own rotated credentials.
 *
 * SECURITY (plan rule 12a, no other app's client id): the client id must not be the dynamic placeholder
 * or a known foreign app id, must match config('minepilot.chatgpt_import_client_id_pattern') when set,
 * and the fresh ID token returned by the refresh must verify (signature, issuer, audience = this client
 * id). A pasted id_token is never trusted or stored: it is old and unverifiable without a nonce.
 */
final class CredentialImporter
{
    public function __construct(
        private readonly OAuthTokenClient $client,
        private readonly OpenIdDiscovery $discovery,
        private readonly IdTokenVerifier $verifier,
        private readonly HostIdProvider $hosts,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws OAuthFailure
     */
    public function import(User $user, array $input): OAuthCredentials
    {
        $clientId = (string) ($input['client_id'] ?? '');
        $refresh = (string) ($input['refresh_token'] ?? '');
        if ($refresh === '' || ($input['access_token'] ?? '') === '' || ! $this->isAcceptableClientId($clientId)) {
            throw new OAuthFailure(OAuthFailure::REASON_INVALID_CREDENTIALS);
        }

        // Refreshing proves the pair is valid and gives this server its own rotated tokens, as OpenAI's
        // self-hosted guide intends ("the VM handles later refreshes").
        $keys = $this->discovery->jwks(); // before the refresh, which uses up the pasted token
        try {
            $tokens = $this->client->refresh($clientId, $refresh);
        } catch (OAuthFailure) {
            throw new OAuthFailure(OAuthFailure::REASON_INVALID_CREDENTIALS);
        }
        if ($tokens->scopes !== [] && ! in_array(ChatGptEndpoints::SCOPE_TOKEN_USE, $tokens->scopes, true)) {
            throw new OAuthFailure(OAuthFailure::REASON_SCOPE_MISSING);
        }

        $identity = $tokens->idToken === null ? null : $this->verifier->verifyWithoutNonce($tokens->idToken, $keys, $clientId);

        return new OAuthCredentials(
            $clientId,
            $tokens->accessToken,
            $tokens->refreshToken ?? $refresh,
            $tokens->idToken,
            $this->clock->timestamp() + $tokens->expiresIn,
            $identity?->email,
            $identity?->subject,
            $tokens->scopes,
            $this->hosts->hostIdFor($user),
        );
    }

    private function isAcceptableClientId(string $clientId): bool
    {
        $pattern = (string) config('minepilot.chatgpt_import_client_id_pattern');

        return $clientId !== ''
            && $clientId !== ChatGptEndpoints::DYNAMIC_CLIENT_ID
            && ! in_array($clientId, ChatGptEndpoints::FOREIGN_CLIENT_IDS, true)
            && ($pattern === '' || preg_match($pattern, $clientId) === 1);
    }
}
