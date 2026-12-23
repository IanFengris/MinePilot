<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

return [
    'generic' => 'Something went wrong in MinePilot.',
    'storage_failed' => 'The panel could not save the conversation. Check its cache and try again.',
    'access_denied' => 'You do not have permission to do that.',
    'access_denied_permission' => 'You do not have the ":permission" permission for this server.',
    'path_not_allowed' => 'The path ":path" is not allowed.',
    'server_not_supported' => 'MinePilot is not available for this server.',
    'provider_error' => [
        'auth' => 'The AI provider rejected your credentials. Check your connection.',
        'rate_limit' => 'The AI provider is rate limiting requests. Try again shortly.',
        'plan_limit' => 'Your ChatGPT plan limit is reached. Try again later or choose another connection.',
        'context_too_long' => 'The conversation is too long for this model. Compact it or start a new conversation.',
        'bad_request' => 'The AI provider rejected the request.',
        'unavailable' => 'The AI provider is currently unavailable.',
        'reauth_required' => 'Sign-in expired, please reconnect.',
        'unknown' => 'The AI provider returned an error.',
    ],
    'plan_hash_mismatch' => 'The plan changed after it was shown. Review the new plan and approve it again.',
    'plan_not_approvable' => 'This plan cannot be approved: :reason',
    'backup_failed' => 'The backup failed, so nothing was changed.',
    'file_changed_since_proposal' => 'The file ":path" changed since the plan was proposed. Ask for a new plan.',
    'server_conflict' => 'The server is suspended, installing, restoring or transferring, so nothing was changed.',
    'unsafe_url' => 'This address is not allowed.',
    'redacted_content_write' => 'The change contains a redacted secret placeholder and was refused.',
];
