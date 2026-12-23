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

    // Largest downloaded plugin or mod (bytes) read back to check the source's hash (64 MiB). The file is held
    // in memory, so keep this below the queue worker's PHP memory_limit.
    'content_hash_max_bytes' => 67108864,

    // Largest server log (bytes) read_console opens to return its last lines (8 MiB).
    'console_log_max_bytes' => 8388608,

    // Largest single attachment (bytes) a user may upload to the chat (10 MiB).
    'max_attachment_bytes' => 10485760,

    // Most text of one attachment that is sent to the AI (bytes, about 50,000 tokens). It is sent again with every step.
    // All attachments of a chat together get at most about a quarter of the model's context window.
    'attachment_text_max_bytes' => 200000,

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

    // Largest answer (bytes) accepted from a user's Ollama server (10 MiB).
    'ollama_max_response_bytes' => 10485760,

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

    // --- Web research (MC-22) -------------------------------------------------

    // Ports SafeHttp may connect to (plan 9.10: only 80 and 443).
    'web_allowed_ports' => [80, 443],

    // Redirects SafeHttp follows; every target is vetted again (plan 9.10: max 3).
    'web_max_redirects' => 3,

    // Timeout (seconds) of a HEAD request through SafeHttp.
    'web_head_timeout_seconds' => 10,

    // User-Agent sent by SafeHttp and the SearXNG client.
    'web_user_agent' => 'MinePilot/0.1 (+https://github.com/IanFengris/minepilot)',

    // Longest page text (characters) handed to the AI after HTML conversion.
    'web_text_max_chars' => 20000,

    // Content types PageFetcher accepts (anything else, such as binaries, is refused).
    'web_allowed_content_types' => ['text/html', 'application/xhtml+xml', 'text/plain'],

    // Search results returned to the AI per web_search call.
    'web_search_max_results' => 5,

    // Timeout (seconds) of the SearXNG request.
    'web_search_timeout_seconds' => 10,

    // Longest snippet (characters) kept per search result.
    'web_search_snippet_chars' => 300,

    // Longest text (characters) stored in an activity event for a web call.
    'web_activity_text_chars' => 300,

    // ---- AI tools (MC-07) ----

    // Longest tool output (characters) handed to the model; longer output is cut with a note.
    'tool_output_max_chars' => 20000,

    // Longest text (characters) stored as input or output of an activity event.
    'tool_activity_io_max_chars' => 2000,

    // search_files: how many folder levels below the start folder are searched.
    'tool_search_max_depth' => 4,

    // search_files: maximum number of matches returned.
    'tool_search_max_results' => 200,

    // search_files: maximum number of folders listed in one search (each one is a call to the node).
    'tool_search_max_directories' => 150,

    // read_console: lines returned when the AI does not say how many.
    'tool_console_default_lines' => 200,

    // read_console: the most lines the AI may ask for.
    'tool_console_max_lines' => 2000,

    // request_read_access: most paths in one request.
    'tool_read_request_max_paths' => 20,

    // request_read_access: longest reason (characters) shown to the user.
    'tool_reason_max_chars' => 500,

    // MC-09 executor: seconds the per-server write lock is held. Must exceed the backup wait plus all steps.
    'executor_lock_seconds' => 3600,

    // MC-09 executor: seconds a job (or a rollback) waits for another writer on the same server.
    'executor_lock_wait_seconds' => 30,

    // MC-09 backups: longest wait (seconds) for a full Pelican backup to complete.
    'backup_wait_seconds' => 600,

    // MC-09 backups: seconds between two checks of a running full backup.
    'backup_poll_seconds' => 5,

    // MC-09 snapshots: filesystem disk and folder that hold file snapshots (never public).
    'snapshot_disk' => 'local',
    'snapshot_path' => 'minepilot/snapshots',

    // MC-09 executor: a write containing this marker would destroy a redacted secret and is refused.
    'redaction_marker' => '«redacted:',

    // MC-09 history: characters of the change summary shown in the table.
    'history_summary_chars' => 80,

    // MC-09 settings page: upper bounds the owner may enter.
    'snapshot_retention_days_max' => 3650,
    'snapshot_max_mb_max' => 102400,

    // ---- MC-08/MC-09 review fixes (R-2) ----

    // Plan limits: steps per plan, characters of title and free text, excluded paths, command length.
    'plan_max_steps' => 25,
    'plan_title_max_length' => 200,
    'plan_text_max_length' => 500,
    'plan_max_exclusions' => 50,
    'plan_command_max_length' => 1000,

    // Longest name (characters) of a backup the AI may create.
    'backup_name_max_length' => 100,

    // Longest unified diff (bytes) stored on the plan card; a step with a longer diff is refused.
    // NOTE: previews hold UNREDACTED file content; MC-12 must redact before the AI sees them.
    'plan_diff_max_chars' => 20000,

    // Plans (newest first) kept in a conversation's history.
    'plan_history_limit' => 20,

    // Power steps: seconds between two state checks, and longest wait for the target state (a restart
    // includes stopping and starting).
    'power_poll_interval_seconds' => 1,
    'power_verify_timeout_seconds' => 180,

    // content_install: versions requested from the source when looking up the approved version
    // (Modrinth allows at most 100). Larger than the list the AI saw, so older versions resolve too.
    'content_resolve_limit' => 100,

    // ---- MC-12 chat runtime ----

    // Seconds one agent step job (one AI round trip plus its read tools) may run. Must be longer than
    // ai_timeout_seconds so a slow provider answer is not cut off by the queue.
    'agent_step_timeout_seconds' => 300,

    // Longest chat message a user may send, in characters.
    'chat_message_max_chars' => 20000,

    // Most paths / exclusions listed in the structured state block of the system prompt.
    'chat_state_block_max_items' => 50,

    // Longest reason / summary text of one plan step in the plan digest the AI sees, in characters.
    'chat_plan_digest_chars' => 300,

    // Database notification when a run needs approval or ends with an error (only if the server panel has
    // database notifications). A finished turn only notifies if it took at least this many seconds.
    'chat_notifications' => true,
    'chat_notify_after_seconds' => 20,

    // Reviewer agent (MC-15).
    'reviewer_input_max_chars' => 20000,
    'reviewer_max_output_tokens' => 4000, // includes the thinking of reasoning models

    // Subagents (MC-13).
    'subagent_max_per_call' => 8,
    'subagent_max_steps' => 30,
    'subagent_job_timeout_seconds' => 900,
    'subagent_text_max_chars' => 4000,
    'subagent_report_max_chars' => 20000,

    // ---- R-3 review fixes (attachments, compaction, exclusions) ----

    // Minutes an attachment stays on disk after it was stored (scheduled PruneAttachmentsJob). Attachments of
    // messages in a live conversation are kept until that conversation ends.
    'attachment_ttl_minutes' => 1440,

    // Most bytes of attachments one user may keep on disk across all servers (50 MiB).
    'max_attachment_total_bytes' => 52428800,

    // Route middleware that throttles the upload endpoint (Laravel throttle syntax: attempts,minutes).
    'attachment_upload_throttle' => 'throttle:30,1',

    // ZipInspector: most entries listed, and the cap (bytes) for one entry read on demand.
    'zip_max_entries' => 500,
    'zip_max_entry_bytes' => 204800,

    // Compaction: longest transcript (characters) sent to the summary model in one request. Older parts are cut.
    'compaction_transcript_max_chars' => 60000,

    // Seconds the "Compact now" job may run. At least ai_timeout_seconds plus slack.
    'compaction_job_timeout_seconds' => 180,

    // Most exclusions (paths or globs the user said not to touch) kept in a conversation's state.
    'conversation_max_exclusions' => 100,

    // ---- Activity dashboard (MC-18/19, MC-21) ----

    // Longest text (characters) of one decision entry (assistant text or reviewer note) in the dashboard.
    'activity_decision_chars' => 300,

    // Most applied changes (each with a diff read from the server) listed in the dashboard.
    'activity_changes_max' => 50,

    // ---- R-3 review fixes (queue, heartbeat, state size) ----

    // agent_step_timeout_seconds (above) is raised to at least 4 x ai_timeout_seconds + 60 in code: one step
    // can hold the compaction call, the AI call (Claude may need two) and a propose_plan reviewer call, one after the other.

    // Seconds a job heartbeat stays valid (raised in code to at least the step timeout). While it is fresh, the
    // failed() hook of that job is ignored, because the queue only re-delivered a job that still runs.
    'job_heartbeat_ttl_seconds' => 420,

    // Smallest queue `retry_after` (seconds) the admin is told to configure. null = the longest MinePilot job
    // timeout (agent step, subagent, plan execution, compaction). Pelican's default is 90, which is too low.
    'queue_retry_after_min_seconds' => null,

    // Finished activity events kept per conversation (oldest finished ones are dropped first; running events
    // and subagent events always stay).
    'activity_keep_events' => 300,

    // Messages kept in the conversation state. Only messages that are already summarised are dropped, and never
    // a tool call that has no result yet.
    'conversation_max_messages' => 400,

    // ---- R-4 review fixes (UI) ----

    // Seconds the bundled model list is cached after the provider's list could not be fetched.
    'model_failure_cache_ttl_seconds' => 60,

    // Timeout (seconds) for fetching a provider's model list or testing a connection.
    'model_list_timeout_seconds' => 10,

    // Deepest nesting of Markdown in an answer; deeper structures stay plain text.
    'markdown_max_nesting' => 20,

    // How often (ms) the page polls during a run while the activity dashboard is open (it is large to re-render).
    'poll_interval_dashboard_ms' => 3000,
];
