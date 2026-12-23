<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// AI provider adapters and ChatGPT plan sign-in strings: minepilot::providers.*
return [
    'test' => [
        'ok' => 'The connection works.',
        'ollama_failed' => 'Could not use this server. Check the address and that Ollama is running.',
    ],
    'oauth' => [
        'failure' => [
            'disabled' => 'Sign in with ChatGPT is turned off by the administrator.',
            'invalid_url' => 'That does not look like the address from the sign-in page. Copy the full address from the address bar.',
            'access_denied' => 'Sign-in was cancelled in ChatGPT. Nothing was connected.',
            'no_pending' => 'The sign-in took too long or was never started. Start it again.',
            'state_mismatch' => 'This address belongs to a different sign-in attempt. Start again and paste the new address.',
            'client_id_missing' => 'The address is incomplete (the sign-in did not return a client id). Start again.',
            'exchange_failed' => 'ChatGPT did not accept the sign-in. Start again.',
            'scope_missing' => 'Your ChatGPT account did not allow using your plan. Try again and approve the request.',
            'id_token_invalid' => 'The sign-in answer could not be verified, so it was rejected.',
            'invalid_credentials' => 'These credentials were not accepted. Check them or use the sign-in button instead.',
            'refresh_rejected' => 'Sign-in expired, please reconnect.',
            'invalid_client' => 'ChatGPT rejected this registration. Disconnect and sign in again.',
            'unavailable' => 'ChatGPT sign-in is temporarily unavailable. Try again shortly.',
        ],
        'disconnect_hint' => 'You can also remove MinePilot\'s access in your ChatGPT settings.',
    ],
];
