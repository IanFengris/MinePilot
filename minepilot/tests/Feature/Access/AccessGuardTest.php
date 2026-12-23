<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Access\PermissionMap;
use MinePilot\Detection\InstalledContentScanner;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\PowerAction;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Exceptions\ServerNotSupported;
use MinePilot\Models\EggMapping;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Tests\Fakes\FakeServerGateway;

/**
 * A user whose can() answers from a fixed list of granted keys. Pelican's real
 * User::can() already gives the owner and admins every key; that part is covered
 * by the real-subuser tests below.
 *
 * @param list<string> $granted
 */
function userWith(array $granted): User
{
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('can')->andReturnUsing(
        static fn (mixed $ability): bool => in_array($ability, $granted, true),
    );

    return $user;
}

/** Every key an unrestricted user (owner or admin) holds. */
function everything(): array
{
    $map = new PermissionMap();
    $keys = [];
    foreach (AiPermission::cases() as $permission) {
        $keys = [...$keys, $map->customKey($permission), ...$map->native($permission)];
    }
    foreach (PowerAction::cases() as $action) {
        $keys = [...$keys, ...$map->nativeForPower($action)];
    }

    return $keys;
}

function minecraftServer(bool $enabled = true): Server
{
    $server = Server::factory()->create();
    EggMapping::factory()->create(['egg_id' => $server->egg_id, 'enabled' => $enabled]);

    return $server;
}

function guard(): AccessGuard
{
    // Detection may run when an egg has no mapping yet; never reach a real Wings from tests.
    app()->instance(ServerGateway::class, new FakeServerGateway());

    return app(AccessGuard::class);
}

test('test_owner_like_user_has_every_ai_permission', function () {
    $server = minecraftServer();
    $user = userWith(everything());

    expect(guard()->aiPermissionsFor($user, $server))->toBe(AiPermission::cases());

    foreach (AiPermission::cases() as $permission) {
        expect(guard()->can($user, $server, $permission))->toBeTrue();
    }
});

test('test_subuser_needs_each_ai_permission_and_its_native_ones', function (AiPermission $permission) {
    $server = minecraftServer();
    $map = new PermissionMap();

    // Has the AI key but lacks the native permission(s) -> denied.
    $onlyAi = userWith([$map->customKey($permission)]);
    expect(guard()->can($onlyAi, $server, $permission))->toBeFalse();

    // Has the native permission(s) but not the AI key -> denied.
    $onlyNative = userWith($map->native($permission));
    expect(guard()->can($onlyNative, $server, $permission))->toBeFalse();

    // Has both -> allowed, and only this one.
    $both = userWith([$map->customKey($permission), ...$map->native($permission)]);
    expect(guard()->can($both, $server, $permission))->toBeTrue()
        ->and(guard()->aiPermissionsFor($both, $server))->toContain($permission);
    guard()->assert($both, $server, $permission);
})->with(AiPermission::cases());

test('test_missing_one_of_several_native_permissions_denies', function () {
    $server = minecraftServer();
    $user = userWith(['minepilot.file_read', 'file.read']); // lacks file.read-content

    expect(guard()->can($user, $server, AiPermission::FileRead))->toBeFalse();
    expect(fn () => guard()->assert($user, $server, AiPermission::FileRead))
        ->toThrow(AccessDenied::class);
});

test('test_denial_names_the_first_missing_permission', function () {
    $server = minecraftServer();

    try {
        guard()->assert(userWith([]), $server, AiPermission::FileWrite);
        $this->fail('Expected AccessDenied');
    } catch (AccessDenied $e) {
        expect($e->permission)->toBe('minepilot.file_write');
    }
});

test('test_non_minecraft_server_is_refused_for_everyone', function () {
    $server = Server::factory()->create(); // no EggMapping
    $user = userWith(everything());

    expect(guard()->can($user, $server, AiPermission::Use))->toBeFalse()
        ->and(guard()->aiPermissionsFor($user, $server))->toBe([]);
    expect(fn () => guard()->assertCanUse($user, $server))->toThrow(ServerNotSupported::class);
    expect(fn () => guard()->assertMinecraft($server))->toThrow(ServerNotSupported::class);
});

test('test_disabled_egg_mapping_is_not_minecraft', function () {
    $server = minecraftServer(enabled: false);

    expect(guard()->isMinecraft($server))->toBeFalse();
    expect(fn () => guard()->assertCanUse(userWith(everything()), $server))
        ->toThrow(ServerNotSupported::class);
});

test('test_assert_can_use_passes_with_use_and_websocket', function () {
    $server = minecraftServer();

    guard()->assertCanUse(userWith(['minepilot.use', 'websocket.connect']), $server);
    expect(fn () => guard()->assertCanUse(userWith(['minepilot.use']), $server))
        ->toThrow(AccessDenied::class);
});

test('test_can_read_requires_file_read_and_native_read_permissions', function () {
    $server = minecraftServer();
    $full = ['minepilot.file_read', 'file.read', 'file.read-content'];

    expect(guard()->canRead(userWith($full), $server, 'plugins/a.yml'))->toBeTrue()
        ->and(guard()->canRead(userWith(['file.read', 'file.read-content']), $server, 'plugins/a.yml'))->toBeFalse()
        ->and(guard()->canRead(userWith(['minepilot.file_read', 'file.read']), $server, 'plugins/a.yml'))->toBeFalse();
});

test('test_can_read_refuses_denied_and_bad_paths', function (string $path) {
    $server = minecraftServer();
    $user = userWith(everything());

    expect(guard()->canRead($user, $server, $path))->toBeFalse();
    expect(fn () => guard()->assertCanRead($user, $server, $path))->toThrow(PathNotAllowed::class);
})->with(['../x', '.pelican/token', '/etc/passwd']);

test('test_can_read_is_false_on_non_minecraft_server', function () {
    $server = Server::factory()->create();

    expect(guard()->canRead(userWith(everything()), $server, 'server.properties'))->toBeFalse();
});

test('test_power_checks_the_single_action', function () {
    $server = minecraftServer();
    $user = userWith(['minepilot.power', 'control.stop']);

    guard()->assertCanPower($user, $server, PowerAction::Stop);
    expect(fn () => guard()->assertCanPower($user, $server, PowerAction::Start))
        ->toThrow(AccessDenied::class);
});

test('test_real_owner_has_every_ai_permission', function () {
    $server = minecraftServer();

    expect(guard()->aiPermissionsFor($server->user, $server))->toBe(AiPermission::cases());
});

test('test_real_subuser_only_gets_granted_permissions', function () {
    $server = minecraftServer();
    $user = User::factory()->create();
    Subuser::query()->create([
        'user_id' => $user->id,
        'server_id' => $server->id,
        'permissions' => ['minepilot.use', 'websocket.connect', 'minepilot.file_read', 'file.read', 'file.read-content'],
    ]);

    expect(guard()->aiPermissionsFor($user, $server))->toBe([AiPermission::Use, AiPermission::FileRead])
        ->and(guard()->can($user, $server, AiPermission::FileWrite))->toBeFalse();
});

test('test_revoked_permission_is_seen_although_pelican_memoized_the_old_answer', function () {
    $server = minecraftServer();
    $user = User::factory()->create();
    $subuser = Subuser::query()->create([
        'user_id' => $user->id,
        'server_id' => $server->id,
        'permissions' => ['minepilot.file_write', 'file.update'],
    ]);
    expect(guard()->can($user, $server, AiPermission::FileWrite))->toBeTrue();

    // Same request context and same Server object, as in a queued job that inherited the context.
    $subuser->update(['permissions' => ['file.update']]);

    expect(guard()->can($user, $server, AiPermission::FileWrite))->toBeFalse();
});

test('test_real_stranger_has_nothing', function () {
    $server = minecraftServer();
    $stranger = User::factory()->create();

    expect(guard()->aiPermissionsFor($stranger, $server))->toBe([]);
});

test('test_server_without_mapping_gets_one_from_egg_metadata', function () {
    $server = Server::factory()->create();
    $server->egg->update(['name' => 'Paper']);

    expect(guard()->isMinecraft($server))->toBeTrue()
        ->and(EggMapping::query()->where('egg_id', $server->egg_id)->value('detected_automatically'))->toBeTrue();
});

test('test_unknown_egg_gets_a_disabled_automatic_mapping', function () {
    $server = Server::factory()->create();
    $server->egg->update(['name' => 'Some Game']);

    expect(guard()->isMinecraft($server))->toBeFalse()
        ->and(EggMapping::query()->where('egg_id', $server->egg_id)->value('enabled'))->toBeFalse();
});

test('test_admin_disabled_mapping_is_not_overridden_by_detection', function () {
    $server = Server::factory()->create();
    $server->egg->update(['name' => 'Paper']);
    EggMapping::factory()->create(['egg_id' => $server->egg_id, 'software' => 'unknown', 'enabled' => false, 'detected_automatically' => false]);

    expect(guard()->isMinecraft($server))->toBeFalse();
});

test('test_file_names_need_read_permission', function () {
    $server = minecraftServer();
    $reader = userWith(['minepilot.file_read', 'file.read', 'file.read-content']);
    $subuser = userWith(['minepilot.use', 'websocket.connect']);
    $readerMay = guard()->canRead($reader, $server, 'plugins');
    $subuserMay = guard()->canRead($subuser, $server, 'plugins');

    $gateway = new FakeServerGateway();
    $gateway->put('plugins/A-1.0.jar', 'x');
    app()->instance(ServerGateway::class, $gateway);
    $scanner = app()->make(InstalledContentScanner::class);

    expect($scanner->scan($server, $readerMay, ServerSoftware::Paper))->toHaveCount(1)
        ->and($scanner->scan($server, $subuserMay, ServerSoftware::Paper))->toBe([]);
});
