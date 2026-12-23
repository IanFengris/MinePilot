<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use MinePilot\Exceptions\MinePilotException;

/**
 * A sign-in, token exchange, refresh or revoke step failed. The reason picks the translated text;
 * the message never contains tokens, codes or the pasted address.
 */
final class OAuthFailure extends MinePilotException
{
    public const REASON_DISABLED = 'disabled';
    public const REASON_INVALID_URL = 'invalid_url';
    public const REASON_ACCESS_DENIED = 'access_denied';
    public const REASON_NO_PENDING = 'no_pending';
    public const REASON_STATE_MISMATCH = 'state_mismatch';
    public const REASON_CLIENT_ID_MISSING = 'client_id_missing';
    public const REASON_EXCHANGE_FAILED = 'exchange_failed';
    public const REASON_SCOPE_MISSING = 'scope_missing';
    public const REASON_ID_TOKEN_INVALID = 'id_token_invalid';
    public const REASON_INVALID_CREDENTIALS = 'invalid_credentials';
    /** The refresh token can no longer be used: the user must sign in again. */
    public const REASON_REFRESH_REJECTED = 'refresh_rejected';
    public const REASON_INVALID_CLIENT = 'invalid_client';
    /** Network or server trouble: keep the credentials and retry later. */
    public const REASON_UNAVAILABLE = 'unavailable';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('OAuth failure: '.$reason);
    }

    public function userMessage(): string
    {
        return __('minepilot::providers.oauth.failure.'.$this->reason);
    }
}
