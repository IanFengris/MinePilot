<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Auth\Events\Logout;
use MinePilot\Conversation\ConversationState;
use MinePilot\Listeners\PurgeConversationsOnLogout;
use MinePilot\Tests\Feature\Chat\ChatFixture as F;
use MinePilot\Tests\Feature\Plans\PlansFixture;

test('test_logout_deletes_every_conversation_of_the_user_and_only_theirs', function () {
    $f = F::make();
    $other = PlansFixture::user(PlansFixture::everything());
    $second = PlansFixture::server();
    $touch = fn (ConversationState $s) => $s->exclusions[] = 'plugins/keep';
    $f->store()->update($f->user->id, $f->server->id, $touch);
    $f->store()->update($f->user->id, $second->id, $touch);
    $f->store()->update($other->id, $f->server->id, $touch);

    app(PurgeConversationsOnLogout::class)->handle(new Logout('web', $f->user));

    expect($f->store()->get($f->user->id, $f->server->id))->toBeNull()
        ->and($f->store()->get($f->user->id, $second->id))->toBeNull()
        ->and($f->store()->get($other->id, $f->server->id))->not->toBeNull();
});

test('test_logout_without_a_user_does_nothing', function () {
    $f = F::make();
    $f->chat()->conversation($f->user, $f->server);

    app(PurgeConversationsOnLogout::class)->handle(new Logout('web', null));

    expect($f->store()->get($f->user->id, $f->server->id))->not->toBeNull();
});

test('test_a_job_that_was_running_at_logout_ends_without_a_trace', function () {
    $f = F::make();
    $f->adapter->queueText('answer nobody reads');
    $f->chat()->conversation($f->user, $f->server);
    $f->store()->update($f->user->id, $f->server->id, fn ($s) => $s->runStatus = MinePilot\Enums\RunStatus::Running);
    $stateBefore = $f->state();

    app(PurgeConversationsOnLogout::class)->handle(new Logout('web', $f->user));
    $outcome = app(MinePilot\Agents\AgentOrchestrator::class)->step(
        $f->user->id, $f->server->id, $stateBefore->id, $stateBefore->runId, 'main', MinePilot\Enums\AgentRole::Main,
    );

    expect($outcome)->toBe(MinePilot\Agents\StepOutcome::Stopped)
        ->and($f->store()->get($f->user->id, $f->server->id))->toBeNull()
        ->and($f->adapter->requests)->toBe([]);
});
