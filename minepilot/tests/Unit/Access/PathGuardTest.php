<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Access\PathGuard;
use MinePilot\Exceptions\PathNotAllowed;

dataset('bad_paths', [
    'parent traversal' => ['../etc/passwd'],
    'nested traversal' => ['plugins/../../etc/passwd'],
    'bare dotdot' => ['..'],
    'trailing dotdot' => ['plugins/..'],
    'dotdot after dot' => ['./../x'],
    'absolute outside root' => ['/etc/passwd'],
    'absolute root-like prefix' => ['/home/container-evil/x'],
    'absolute traversal out of root' => ['/home/container/../../etc/passwd'],
    'nul byte' => ["server.properties\0.txt"],
    'nul byte only' => ["\0"],
    'newline' => ["plugins/a\nb"],
    'backslash' => ['plugins\\evil.jar'],
    'backslash traversal' => ['..\\..\\windows'],
    'windows absolute' => ['C:\\Windows\\system32'],
    'encoded dotdot' => ['%2e%2e/etc/passwd'],
    'encoded slash' => ['plugins%2f..%2fx'],
    'encoded backslash' => ['plugins%5cx'],
    'denied pelican dir' => ['.pelican/secret'],
    'denied wings file' => ['.wings-config'],
    'denied inside absolute root' => ['/home/container/.pelican/x'],
    'denied, case-insensitive' => ['.PELICAN/x'],
    'denied dir via dot segment' => ['plugins/../.pelican/x'],
]);

test('test_rejects_bad_paths', function (string $path) {
    expect(fn () => (new PathGuard())->assertAllowed($path))->toThrow(PathNotAllowed::class);
})->with('bad_paths');

test('test_normalizes_good_paths', function (string $input, string $expected) {
    expect((new PathGuard())->normalize($input))->toBe($expected);
})->with([
    ['plugins/Essentials/config.yml', 'plugins/Essentials/config.yml'],
    ['./plugins//a/./b.yml', 'plugins/a/b.yml'],
    ['plugins/', 'plugins'],
    ['', ''],
    ['.', ''],
    ['/home/container', ''],
    ['/home/container/', ''],
    ['/home/container/plugins/a.jar', 'plugins/a.jar'],
    ['world/..data', 'world/..data'],
    ['a/.hidden', 'a/.hidden'],
]);

test('test_normalize_is_idempotent', function () {
    $guard = new PathGuard();
    $once = $guard->normalize('/home/container/./plugins//x.yml');

    expect($guard->normalize($once))->toBe($once);
});

test('test_assert_allowed_returns_normalized_path', function () {
    expect((new PathGuard())->assertAllowed('./plugins//x.yml'))->toBe('plugins/x.yml');
});

test('test_denied_paths_come_from_config', function () {
    config()->set('minepilot.denied_paths', ['secrets', '*.key']);
    $guard = new PathGuard();

    expect($guard->assertAllowed('.pelican/x'))->toBe('.pelican/x');
    expect(fn () => $guard->assertAllowed('secrets/a.txt'))->toThrow(PathNotAllowed::class);
    expect(fn () => $guard->assertAllowed('plugins/tls.key'))->toThrow(PathNotAllowed::class);
});

test('test_custom_container_root_is_respected', function () {
    config()->set('minepilot.container_root', '/srv/data');
    $guard = new PathGuard();

    expect($guard->normalize('/srv/data/x'))->toBe('x');
    expect(fn () => $guard->normalize('/home/container/x'))->toThrow(PathNotAllowed::class);
});
