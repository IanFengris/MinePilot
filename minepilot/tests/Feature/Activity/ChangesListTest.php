<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Activity\ChangesList;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Models\ChangeRecord;
use MinePilot\Tests\Feature\Executor\ExecutorFixture as Fx;

test('test_changes_list_shows_the_diff_of_applied_changes_of_this_conversation', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', "new\n", "old\n")]);
    $fx->gateway->put('server.properties', "old\n");
    $fx->run();
    $state = $fx->state();
    ChangeRecord::query()->update(['conversation_id' => $state->id]);

    $items = app(ChangesList::class)->build($state, $fx->user, $fx->server);

    expect($items)->toHaveCount(1)
        ->and($items[0]->path)->toBe('server.properties')
        ->and($items[0]->diff)->toContain('-old')->toContain('+new');
});

test('test_changes_list_skips_other_conversations_and_non_applied_changes', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', "new\n", "old\n")]);
    $fx->gateway->put('server.properties', "old\n");
    $fx->run();
    $state = $fx->state();

    // The record belongs to another conversation id (factory/executor default): not listed.
    ChangeRecord::query()->update(['conversation_id' => (string) \Illuminate\Support\Str::uuid()]);
    expect(app(ChangesList::class)->build($state, $fx->user, $fx->server))->toBe([]);

    ChangeRecord::query()->update(['conversation_id' => $state->id, 'status' => ChangeStatus::RolledBack]);
    expect(app(ChangesList::class)->build($state, $fx->user, $fx->server))->toBe([]);
});

test('test_changes_list_refuses_a_conversation_of_another_user', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', "new\n", "old\n")]);
    $fx->gateway->put('server.properties', "old\n");
    $fx->run();
    $state = $fx->state();
    ChangeRecord::query()->update(['conversation_id' => $state->id]);

    $other = \App\Models\User::factory()->create();

    expect(app(ChangesList::class)->build($state, $other, $fx->server))->toBe([]);
});
