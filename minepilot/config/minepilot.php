<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

/*
 * MinePilot configuration.
 *
 * Pelican's plugin loader `require`s this file and stores the result under
 * config('minepilot') automatically (PluginService::loadPlugins), so every key
 * is read as config('minepilot.<key>').
 *
 * Rule (plan section 2.4): tunable numbers live here, never inside classes.
 */

return [
    // Queue name MinePilot jobs are dispatched on. Pelican's worker runs
    // `queue:work` without --queue, so it only listens to "default".
    'queue' => env('MINEPILOT_QUEUE', 'default'),

    // Log channel used by Log::channel(config('minepilot.log_channel')).
    // Follows Pelican's own default channel ("daily") unless overridden.
    'log_channel' => env('MINEPILOT_LOG_CHANNEL', env('LOG_CHANNEL', 'daily')),

    // Idle time (minutes) after which a temporary conversation is deleted.
    // Refreshed on every write to the conversation.
    'conversation_ttl_minutes' => 1440,

    // How often (ms) the AI Assistant page polls while a run is active.
    'poll_interval_ms' => 1000,

    // How often (seconds) the top-bar status pill polls the status endpoint.
    'status_poll_seconds' => 5,

    // Fraction of the model context window at which automatic compaction starts.
    'compaction_threshold' => 0.75,

    // Tokens kept free for the model's answer when computing the context ratio.
    'response_reserve_tokens' => 8000,

    // Safety stop against endless tool loops in one turn. NOT a usage limit.
    'max_steps_per_turn' => 50,

    // Largest file (bytes) the AI may read from a server in one call.
    'max_file_read_bytes' => 512000,

    // Largest single attachment (bytes) a user may upload to the chat (10 MiB).
    'max_attachment_bytes' => 10485760,

    // Maximum number of attachments in a single chat message.
    'max_attachments_per_message' => 10,

    // Timeout (seconds) for fetching one web page through SafeHttp.
    'web_fetch_timeout_seconds' => 15,

    // Maximum response size (bytes) accepted when fetching a web page.
    'web_fetch_max_bytes' => 2000000,

    // Base URL of a SearXNG instance for web search. Empty = use the AI
    // provider's native web search where available.
    'searxng_url' => env('MINEPILOT_SEARXNG_URL'),

    // Defaults for the per-server settings row (minepilot_server_settings),
    // created lazily the first time a server needs it.
    'snapshot_defaults' => [
        // Delete file snapshots older than this many days.
        'snapshot_retention_days' => 30,
        // Delete the oldest snapshots first once a server's snapshots exceed this size (MB).
        'snapshot_max_mb' => 200,
        // Create a full Pelican backup before plans containing a major step.
        'full_backup_before_major' => true,
        // Automatically roll back applied file steps when a later step fails.
        'auto_rollback' => false,
    ],

    // StepType values that count as "major" and trigger a full backup first.
    'major_step_types' => [
        'file_delete',
        'archive_extract',
        'content_install',
        'content_remove',
        'backup_restore',
    ],

    // Root directory of a server's files inside its container.
    'container_root' => '/home/container',

    // Glob patterns the AI may never touch, relative to the container root.
    'denied_paths' => ['.pelican*', '.wings*'],

    // Timeout in seconds for calls to AI provider APIs.
    'ai_timeout_seconds' => 120,

    // Minutes a Minecraft detection result is cached per server.
    'detection_cache_minutes' => 10,

    // Admin switch: allow Ollama base URLs that point to private/loopback IPs.
    // Off by default because it relaxes the SafeHttp SSRF rules (plan MC-03).
    'allow_private_ollama' => (bool) env('MINEPILOT_ALLOW_PRIVATE_OLLAMA', false),

    // Admin switch: "Sign in with ChatGPT" subscription login (plan section 7a, R4a).
    'chatgpt_plan_login' => (bool) env('MINEPILOT_CHATGPT_PLAN_LOGIN', true),

    // Ports an Ollama base URL may use. Ignored (any port) when allow_private_ollama is on.
    'ollama_allowed_ports' => [80, 443, 8080, 8443, 11434],

    // Timeout (seconds) for calls to OpenAI's token, revoke and discovery endpoints.
    // Must stay well below the refresh lock time so a slow call cannot outlive its lock.
    'oauth_timeout_seconds' => 15,

    // Refresh the ChatGPT access token when it expires in less than this many seconds.
    'oauth_refresh_margin_seconds' => 300,

    // The token refresh lock is held for oauth_timeout_seconds + this buffer (seconds).
    'oauth_refresh_lock_buffer_seconds' => 15,

    // How long (seconds) a job waits for another job's token refresh before giving up.
    'oauth_refresh_wait_seconds' => 20,

    // How long (seconds) a started "Sign in with ChatGPT" attempt stays valid.
    'oauth_pending_ttl_seconds' => 600,

    // Random bytes behind the OAuth state and nonce values (hex encoded, so twice as long).
    'oauth_random_bytes' => 16,

    // Optional regex the client_id of "Import credentials" must match (empty = no check).
    // Use it to pin the format of ids your own sign-ins received.
    'chatgpt_import_client_id_pattern' => '',

    // Seconds a provider's model list is cached per user and provider.
    'model_cache_ttl_seconds' => 3600,

    // Wings version shown in the "recommended" banner when a node runs older (R18).
    'recommended_wings_version' => '1.0.0',
];
