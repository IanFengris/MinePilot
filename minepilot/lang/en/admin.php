<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Admin area strings: minepilot::admin.*
return [
    'settings' => [
        'chatgpt_plan_login' => 'Allow "Sign in with ChatGPT"',
        'chatgpt_plan_login_help' => 'Lets users connect their own ChatGPT Plus/Pro plan. Env: MINEPILOT_CHATGPT_PLAN_LOGIN.',
        'allow_private_ollama' => 'Allow private Ollama addresses',
        'allow_private_ollama_help' => 'Lets users point Ollama at private or loopback IPs. Only enable this if you trust all users. Env: MINEPILOT_ALLOW_PRIVATE_OLLAMA.',
        'searxng_url' => 'SearXNG URL',
        'searxng_url_help' => 'Optional. Used for web search when the AI provider has no native search. Env: MINEPILOT_SEARXNG_URL.',
    ],
];
