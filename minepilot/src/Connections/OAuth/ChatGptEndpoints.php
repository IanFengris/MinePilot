<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

/**
 * Fixed values of OpenAI's "Sign in with ChatGPT" token-sharing flow (plan section 7a), taken from
 * developers.openai.com/siwc/token-sharing-open-source on 2026-12-22. Holds no state.
 */
final class ChatGptEndpoints
{
    public const ISSUER = 'https://auth.openai.com';
    public const AUTHORIZE = 'https://auth.openai.com/api/accounts/authorize';
    public const TOKEN = 'https://auth.openai.com/api/accounts/oauth/token';
    public const DISCOVERY = 'https://auth.openai.com/.well-known/openid-configuration';

    /** Host that the discovery document's endpoints must stay on. */
    public const AUTH_HOST = 'auth.openai.com';

    /** The audience of the tokens and the API the access token is used for. */
    public const RESOURCE = 'https://api.openai.com/v1';

    /** Placeholder client id used only for the first, registering sign-in. Never stored as the issued id. */
    public const DYNAMIC_CLIENT_ID = 'dynamic_agent_client';

    /**
     * Client ids of OTHER apps that must never be used here (plan rule 12a: only the id issued to
     * this registration). Not exhaustive; it backs up the id_token audience check on Import.
     */
    public const FOREIGN_CLIENT_IDS = ['app_EMoamEEZ73f0CkXaXp7hrann'];

    public const AGENT_NAME = 'MinePilot';

    /** Must be 127.0.0.1 (never "localhost"). Nothing listens there: the user pastes the address back. */
    public const REDIRECT_URI = 'http://127.0.0.1:1455/auth/callback';

    public const SCOPE_TOKEN_USE = 'chatgpt.tokens.use.direct';
    public const SCOPES = 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct';

    private function __construct()
    {
    }
}
