<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// AI Connections page strings: minepilot::connections.*
return [
    'page' => [
        'title' => 'AI Connections',
    ],
    'status' => [
        'not_connected' => 'Not connected',
        'connected' => 'Connected',
        'error' => 'Error',
    ],
    'reauth' => 'Sign-in expired, please reconnect.',
    'badges' => [
        'default' => 'Default',
    ],
    'buttons' => [
        'connect' => 'Connect',
        'test' => 'Test',
        'disconnect' => 'Disconnect',
        'set_default' => 'Set default',
    ],
    'providers' => [
        'openai' => ['description' => 'GPT models with an OpenAI API key.'],
        'chatgpt_plan' => ['description' => 'Use your own ChatGPT plan instead of an API key.'],
        'anthropic' => [
            'description' => 'Claude models with an Anthropic API key.',
            'hint' => "Claude Pro/Max subscriptions can't be used by other apps (Anthropic's rule). Use an API key from console.anthropic.com.",
        ],
        'gemini' => ['description' => 'Gemini models with a Google AI API key.'],
        'openrouter' => ['description' => 'Many models through one OpenRouter API key.'],
        'ollama' => ['description' => 'Models you host yourself with Ollama.'],
    ],
    'fields' => [
        'api_key' => 'API key',
        'api_key_optional' => 'Only needed when your server asks for one, for example behind a reverse proxy.',
        'base_url' => 'Base URL',
        'base_url_help' => 'The address of your Ollama server, including http:// or https://.',
        'base_url_placeholder' => 'http://localhost:11434',
        'default_model' => 'Default model',
    ],
    'connect' => [
        'heading' => 'Connect :provider',
    ],
    'disconnect' => [
        'heading' => 'Disconnect this provider?',
        'description' => 'The stored credentials are deleted. You can connect again at any time.',
        'description_chatgpt' => 'The sign-in is revoked and the stored tokens are deleted. You can also remove MinePilot\'s access in your ChatGPT settings.',
    ],
    'default' => [
        'heading' => 'Set as default',
    ],
    'chatgpt' => [
        'sign_in' => 'Sign in with ChatGPT',
        'heading' => 'Sign in with ChatGPT',
        'steps' => 'Open the sign-in page, sign in and approve. Your browser will then show an error page at 127.0.0.1. That is expected. Copy the full address from the address bar and paste it below.',
        'open_link' => 'Open the ChatGPT sign-in page',
        'paste_label' => 'Paste the address here',
        'import_instead' => 'Import credentials instead',
        'import_heading' => 'Import ChatGPT credentials',
        'import_help' => 'Run the official sign-in on your own computer and paste the credential JSON (client_id, access_token, refresh_token, id_token).',
        'import_label' => 'Credential JSON',
        'connected_as' => 'Connected as :email · uses your ChatGPT plan',
    ],
    'notifications' => [
        'connected' => 'Connected.',
        'disconnected' => 'Disconnected.',
        'default_set' => 'Default updated.',
        'test_ok' => 'Connection works.',
        'test_failed' => 'Connection test failed.',
    ],
    'errors' => [
        'unsupported_provider' => 'This provider does not use an API key.',
        'missing_key' => 'Enter an API key.',
        'missing_base_url' => 'Enter the base URL of your server.',
        'not_connected' => 'This provider is not connected.',
        'unknown_model' => 'That model is not available for this connection.',
    ],
];
