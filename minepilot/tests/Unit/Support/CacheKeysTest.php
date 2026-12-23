<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Support\CacheKeys;

test('test_keys_are_prefixed_and_scoped', function () {
    expect(CacheKeys::conversation(1, 2))->toBe('minepilot:conversation:1:2')
        ->and(CacheKeys::userIndex(1))->toBe('minepilot:user_index:1')
        ->and(CacheKeys::oauthPending(1))->toBe('minepilot:oauth_pending:1')
        ->and(CacheKeys::tokenRefresh(5))->toBe('minepilot:token_refresh:5')
        ->and(CacheKeys::serverWriteLock(3))->toBe('minepilot:server_write:3')
        ->and(CacheKeys::runLock(1, 2))->toBe('minepilot:run:1:2');
});

test('test_keys_differ_per_user_and_server', function () {
    expect(CacheKeys::conversation(1, 2))->not->toBe(CacheKeys::conversation(2, 1))
        ->and(CacheKeys::conversation(1, 2))->not->toBe(CacheKeys::conversationLock(1, 2))
        ->and(CacheKeys::runLock(1, 2))->not->toBe(CacheKeys::conversation(1, 2));
});
