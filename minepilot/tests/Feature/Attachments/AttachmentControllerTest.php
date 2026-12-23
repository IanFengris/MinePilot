<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\Server;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use MinePilot\Models\EggMapping;
use MinePilot\Providers\RouteServiceProvider;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Tests\Fakes\FakeServerGateway;

beforeEach(function () {
    Storage::fake('local');
    app()->instance(ServerGateway::class, new FakeServerGateway());
    app()->register(RouteServiceProvider::class);
});

function attOwnedServer(bool $minecraft = true): Server
{
    $server = Server::factory()->create();
    EggMapping::factory()->create(['egg_id' => $server->egg_id, 'enabled' => $minecraft]);

    return $server;
}

test('test_owner_can_upload_attachments', function () {
    $server = attOwnedServer();

    $response = $this->actingAs($server->user)->postJson(
        "/minepilot/servers/{$server->id}/attachments",
        ['files' => [UploadedFile::fake()->createWithContent('a.txt', 'hello')]],
    );

    $response->assertCreated()->assertJsonPath('attachments.0.name', 'a.txt')->assertJsonPath('attachments.0.kind', 'text');
});

test('test_unsupported_file_gets_422_with_a_message', function () {
    $server = attOwnedServer();

    $this->actingAs($server->user)->postJson(
        "/minepilot/servers/{$server->id}/attachments",
        ['files' => [UploadedFile::fake()->createWithContent('a.exe', 'MZ')]],
    )->assertStatus(422)->assertJsonPath('attachments', []);
});

test('test_too_many_files_in_one_request_are_refused', function () {
    config()->set('minepilot.max_attachments_per_message', 2);
    $server = attOwnedServer();
    $files = [];
    foreach (['a', 'b', 'c'] as $name) {
        $files[] = UploadedFile::fake()->createWithContent($name.'.txt', 'x');
    }

    $this->actingAs($server->user)->postJson("/minepilot/servers/{$server->id}/attachments", ['files' => $files])
        ->assertStatus(422);
});

test('test_a_server_the_user_cannot_access_is_404', function () {
    $server = attOwnedServer();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->postJson(
        "/minepilot/servers/{$server->id}/attachments",
        ['file' => UploadedFile::fake()->createWithContent('a.txt', 'x')],
    )->assertNotFound();
});

test('test_non_minecraft_server_is_forbidden', function () {
    $server = attOwnedServer(false);

    $this->actingAs($server->user)->postJson(
        "/minepilot/servers/{$server->id}/attachments",
        ['file' => UploadedFile::fake()->createWithContent('a.txt', 'x')],
    )->assertForbidden();
});

test('test_guests_cannot_upload', function () {
    $server = attOwnedServer();

    $this->postJson(
        "/minepilot/servers/{$server->id}/attachments",
        ['file' => UploadedFile::fake()->createWithContent('a.txt', 'x')],
    )->assertUnauthorized();
});
