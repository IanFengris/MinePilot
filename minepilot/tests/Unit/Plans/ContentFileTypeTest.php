<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\ServerSoftware;
use MinePilot\Plans\ContentDirectories;
use MinePilot\Sources\SafeFileName;

test('test_phar_is_installable_on_pocketmine_only', function () {
    $directories = new ContentDirectories();

    expect(SafeFileName::clean('Economy.phar'))->toBe('Economy.phar')
        ->and(SafeFileName::clean('[1.20.1] SecurityCraft v1.9.jar'))->not->toBeNull()
        ->and($directories->allowsFileName('Economy.phar', ServerSoftware::PocketMine))->toBeTrue()
        ->and($directories->allowsFileName('Economy.phar', ServerSoftware::Paper))->toBeFalse()
        ->and($directories->allowsFileName('Economy.PHAR', ServerSoftware::Fabric))->toBeFalse()
        ->and($directories->allowsFileName('Economy.jar', ServerSoftware::PocketMine))->toBeFalse()
        ->and($directories->allowsFileName('Economy.jar', ServerSoftware::Paper))->toBeTrue();
});
