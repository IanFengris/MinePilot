<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\Role;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\RunStatus;
use MinePilot\Filament\Server\Pages\AiAssistant;
use MinePilot\Livewire\StatusPill;
use MinePilot\MinePilotPlugin;
use MinePilot\Models\EggMapping;
use MinePilot\Providers\RouteServiceProvider;
use MinePilot\Support\CacheKeys;

beforeEach(function () {
    Cache::flush();
    app()->register(RouteServiceProvider::class);

    // Pelican loads no plugins in tests: register MinePilot on the server panel and reload the panel routes,
    // so the pill links to the page route that the real plugin registration creates.
    Filament\Facades\Filament::getPanel('server')->plugin(new MinePilotPlugin());
    require base_path('vendor/filament/filament/routes/web.php');
    app('router')->getRoutes()->refreshNameLookups();
});

function statusServer(bool $minecraft = true): Server
{
    $server = Server::factory()->create();
    EggMapping::factory()->create(['egg_id' => $server->egg_id, 'enabled' => $minecraft]);

    return $server;
}

function statusSet(User $user, Server $server, RunStatus $status): void
{
    app(ConversationStore::class)->update($user->id, $server->id, static function ($state) use ($status): void {
        $state->runStatus = $status;
    });
}

test('test_status_endpoint_reports_each_state', function (RunStatus $stored, string $expected) {
    $server = statusServer();
    statusSet($server->user, $server, $stored);

    $this->actingAs($server->user)->getJson("/minepilot/servers/{$server->id}/status")
        ->assertOk()->assertExactJson(['status' => $expected]);
})->with([
    [RunStatus::Idle, 'idle'],
    [RunStatus::Running, 'running'],
    [RunStatus::WaitingForUser, 'waiting_for_user'],
    [RunStatus::Executing, 'executing'],
    [RunStatus::Failed, 'failed'],
    [RunStatus::Cancelling, 'running'],
]);

test('test_no_conversation_is_idle_and_is_not_created', function () {
    $server = statusServer();

    $this->actingAs($server->user)->getJson("/minepilot/servers/{$server->id}/status")
        ->assertOk()->assertJsonPath('status', 'idle');

    expect(Cache::has(CacheKeys::conversation($server->user->id, $server->id)))->toBeFalse();
});

test('test_reading_the_status_does_not_change_the_conversation', function () {
    $server = statusServer();
    statusSet($server->user, $server, RunStatus::Running);
    $before = app(ConversationStore::class)->get($server->user->id, $server->id)->version;

    $this->actingAs($server->user)->getJson("/minepilot/servers/{$server->id}/status")->assertOk();

    expect(app(ConversationStore::class)->get($server->user->id, $server->id)->version)->toBe($before);
});

test('test_another_users_server_is_404_and_never_leaks_their_status', function () {
    $server = statusServer();
    statusSet($server->user, $server, RunStatus::WaitingForUser);
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->getJson("/minepilot/servers/{$server->id}/status")->assertNotFound();
});

test('test_status_is_per_user_not_per_server', function () {
    $server = statusServer();
    $admin = User::factory()->create();
    $admin->syncRoles(Role::getRootAdmin());
    statusSet($server->user, $server, RunStatus::Running);

    $this->actingAs($admin)->getJson("/minepilot/servers/{$server->id}/status")
        ->assertOk()->assertJsonPath('status', 'idle');
});

test('test_non_minecraft_server_is_forbidden', function () {
    $server = statusServer(false);

    $this->actingAs($server->user)->getJson("/minepilot/servers/{$server->id}/status")->assertForbidden();
});

test('test_guests_cannot_read_the_status', function () {
    $server = statusServer();

    $this->getJson("/minepilot/servers/{$server->id}/status")->assertUnauthorized();
});

test('test_pill_is_hidden_when_idle', function () {
    $server = statusServer();
    $this->actingAs($server->user);
    Filament\Facades\Filament::setTenant($server);

    Livewire::test(StatusPill::class)->assertSet('serverId', $server->id)->assertDontSee('MinePilot')->assertSeeHtml('wire:poll.5s');
});

test('test_pill_texts_per_state', function (RunStatus $status, string $text) {
    $server = statusServer();
    statusSet($server->user, $server, $status);
    $this->actingAs($server->user);
    Filament\Facades\Filament::setTenant($server);

    Livewire::test(StatusPill::class)->assertSee($text);
})->with([
    [RunStatus::Running, 'MinePilot is working…'],
    [RunStatus::Executing, 'MinePilot is working…'],
    [RunStatus::WaitingForUser, 'MinePilot needs your approval'],
    [RunStatus::Failed, 'MinePilot finished with an error'],
]);

test('test_pill_stays_hidden_for_a_user_without_access_to_the_server', function () {
    $server = statusServer();
    statusSet($server->user, $server, $status = RunStatus::Running);
    $stranger = User::factory()->create();
    $this->actingAs($stranger);
    Filament\Facades\Filament::setTenant($server);

    Livewire::test(StatusPill::class)->assertDontSee('MinePilot');
});

test('test_pill_poll_interval_comes_from_config', function () {
    config()->set('minepilot.status_poll_seconds', 9);
    $server = statusServer();
    $this->actingAs($server->user);
    Filament\Facades\Filament::setTenant($server);

    Livewire::test(StatusPill::class)->assertSeeHtml('wire:poll.9s');
});

test('test_badge_values', function (RunStatus $status, ?string $badge, string $color) {
    $server = statusServer();
    $this->actingAs($server->user);
    Filament\Facades\Filament::setTenant($server);
    statusSet($server->user, $server, $status);

    expect(AiAssistant::getNavigationBadge())->toBe($badge)
        ->and(AiAssistant::getNavigationBadgeColor())->toBe($color);
})->with([
    [RunStatus::Idle, null, 'gray'],
    [RunStatus::Failed, null, 'gray'],
    [RunStatus::Running, '…', 'gray'],
    [RunStatus::Executing, '…', 'gray'],
    [RunStatus::WaitingForUser, '!', 'warning'],
]);

test('test_required_two_factor_setup_blocks_the_plain_routes', function () {
    config(['panel.auth.2fa_required' => 2]);
    $server = statusServer();

    $this->actingAs($server->user)->getJson("/minepilot/servers/{$server->id}/status")->assertForbidden();
    $this->actingAs($server->user)->postJson("/minepilot/servers/{$server->id}/attachments")->assertForbidden();

    $server->user->forceFill(['mfa_app_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($server->user->fresh())->getJson("/minepilot/servers/{$server->id}/status")->assertOk();
});
