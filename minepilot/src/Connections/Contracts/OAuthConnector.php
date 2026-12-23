<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\Contracts;

use App\Models\User;
use MinePilot\Models\AiConnection;

/**
 * Subscription-style login (plan section 7a). Implemented by MC-04 (ChatGptPlanConnector).
 * Every method works only for the given user; tokens never leave the server.
 */
interface OAuthConnector
{
    /** Starts the flow and returns the sign-in URL the user opens in a new tab. */
    public function start(User $user): string;

    /** Finishes the flow from the address the user pasted back. */
    public function completeFromPastedUrl(User $user, string $pastedUrl): AiConnection;

    /**
     * Fallback: stores credentials from the official flow run locally.
     *
     * @param  array<string, mixed>  $credentials  client_id, access_token, refresh_token, id_token
     */
    public function importCredentials(User $user, array $credentials): AiConnection;

    /** Revokes the refresh token (best effort) and deletes the connection row. */
    public function disconnect(AiConnection $connection): void;
}
