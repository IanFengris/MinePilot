<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Exceptions\StorageFailed;
use Illuminate\Cache\ArrayStore;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\RunStatus;
use MinePilot\Support\CacheKeys;
use MinePilot\Support\Clock;

beforeEach(function () {
    config(['cache.default' => 'array']);
    Cache::flush();
    $this->store = new ConversationStore(new Clock());
});

test('test_get_returns_null_when_missing', function () {
    expect($this->store->get(1, 2))->toBeNull();
});

test('test_update_creates_applies_mutator_and_bumps_version', function () {
    $first = $this->store->update(1, 2, fn (ConversationState $s) => $s->mode = ChatMode::Agent);
    $second = $this->store->update(1, 2, fn (ConversationState $s) => $s->runStatus = RunStatus::Running);

    expect($first->version)->toBe(1)
        ->and($second->version)->toBe(2)
        ->and($second->id)->toBe($first->id);

    $stored = $this->store->get(1, 2);
    expect($stored->mode)->toBe(ChatMode::Agent)
        ->and($stored->runStatus)->toBe(RunStatus::Running)
        ->and($stored->version)->toBe(2);
});

test('test_sequential_updates_do_not_lose_each_others_changes', function () {
    $this->store->update(1, 2, fn (ConversationState $s) => $s->exclusions[] = 'a');
    $this->store->update(1, 2, fn (ConversationState $s) => $s->exclusions[] = 'b');

    expect($this->store->get(1, 2)->exclusions)->toBe(['a', 'b']);
});

test('test_get_or_create_returns_existing_conversation', function () {
    $created = $this->store->getOrCreate(1, 2);
    $again = $this->store->getOrCreate(1, 2);

    expect($again->id)->toBe($created->id);
});

test('test_conversations_are_isolated_per_user_and_server', function () {
    $this->store->update(1, 2, fn (ConversationState $s) => $s->exclusions[] = 'x');

    expect($this->store->get(1, 3))->toBeNull()
        ->and($this->store->get(2, 2))->toBeNull();
});

test('test_delete_removes_one_conversation', function () {
    $this->store->getOrCreate(1, 2);
    $this->store->getOrCreate(1, 3);

    $this->store->delete(1, 2);

    expect($this->store->get(1, 2))->toBeNull()
        ->and($this->store->get(1, 3))->not->toBeNull();
});

test('test_delete_all_for_user_removes_only_that_users_conversations', function () {
    $this->store->getOrCreate(1, 2);
    $this->store->getOrCreate(1, 3);
    $this->store->getOrCreate(2, 2);

    $this->store->deleteAllForUser(1);

    expect($this->store->get(1, 2))->toBeNull()
        ->and($this->store->get(1, 3))->toBeNull()
        ->and($this->store->get(2, 2))->not->toBeNull()
        ->and(Cache::has(CacheKeys::userIndex(1)))->toBeFalse();
});

test('test_ttl_is_refreshed_on_every_write', function () {
    config(['minepilot.conversation_ttl_minutes' => 10]);

    $this->store->getOrCreate(1, 2);
    $this->travel(9)->minutes();
    $this->store->update(1, 2, fn (ConversationState $s) => $s->summary = 'kept alive');
    $this->travel(9)->minutes();

    expect($this->store->get(1, 2)?->summary)->toBe('kept alive');

    $this->travel(2)->minutes();
    expect($this->store->get(1, 2))->toBeNull();
});

test('test_the_cache_holds_only_encrypted_text_and_a_replaced_key_starts_a_new_chat', function () {
    $this->store->update(1, 2, fn (ConversationState $s) => $s->exclusions[] = 'private-path');

    $raw = Cache::get(CacheKeys::conversation(1, 2));
    expect($raw)->toBeString()->and($raw.base64_decode($raw))->not->toContain('private-path')
        ->and($this->store->get(1, 2)->exclusions)->toBe(['private-path']);

    Crypt::swap(new Encrypter(str_repeat('k', 32), 'AES-256-CBC'));
    expect($this->store->get(1, 2))->toBeNull()
        ->and($this->store->getOrCreate(1, 2)->exclusions)->toBe([]);
});

test('test_a_cache_that_cannot_write_is_an_error_not_a_silent_loss', function () {
    Cache::extend('full', fn () => Cache::repository(new class () extends ArrayStore {
        public function put($key, $value, $seconds)
        {
            return false;
        }
    }));
    config(['cache.stores.full' => ['driver' => 'full'], 'cache.default' => 'full']);

    expect(fn () => $this->store->update(1, 2, static function (): void {
    }))->toThrow(StorageFailed::class);
});
