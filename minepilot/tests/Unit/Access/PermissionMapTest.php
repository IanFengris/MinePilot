<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Access\PermissionMap;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\PowerAction;

test('test_every_ai_permission_has_a_native_mapping', function () {
    $map = new PermissionMap();

    foreach (AiPermission::cases() as $permission) {
        expect($map->native($permission))->not->toBeEmpty();
    }
});

test('test_native_permissions_follow_plan_section_5_1', function () {
    $map = new PermissionMap();

    expect($map->native(AiPermission::Use))->toBe(['websocket.connect'])
        ->and($map->native(AiPermission::FileRead))->toBe(['file.read', 'file.read-content'])
        ->and($map->native(AiPermission::FileWrite))->toBe(['file.update'])
        ->and($map->native(AiPermission::FileCreate))->toBe(['file.create'])
        ->and($map->native(AiPermission::FileDelete))->toBe(['file.delete'])
        ->and($map->native(AiPermission::ConsoleRead))->toBe(['file.read-content'])
        ->and($map->native(AiPermission::ConsoleCommand))->toBe(['control.console'])
        ->and($map->native(AiPermission::PlayerManage))->toBe(['control.console'])
        ->and($map->native(AiPermission::ContentManage))->toBe(['file.create', 'file.delete'])
        ->and($map->native(AiPermission::BackupManage))->toBe(['backup.create'])
        ->and($map->native(AiPermission::BackupRestore))->toBe(['backup.restore'])
        ->and($map->native(AiPermission::Power))->toBe(['control.start', 'control.stop', 'control.restart']);
});

test('test_power_and_extract_helpers', function () {
    $map = new PermissionMap();

    expect($map->nativeForPower(PowerAction::Stop))->toBe(['control.stop'])
        ->and($map->nativeForExtract())->toBe(['file.create', 'file.archive'])
        ->and($map->customKey(AiPermission::FileRead))->toBe('minepilot.file_read');
});
