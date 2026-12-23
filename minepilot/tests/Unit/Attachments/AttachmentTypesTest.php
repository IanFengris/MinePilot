<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Attachments\AttachmentKind;
use MinePilot\Attachments\AttachmentTypes;

test('test_maps_extensions_to_kinds', function () {
    $types = new AttachmentTypes();

    foreach (['a.txt', 'latest.LOG', 'a.yml', 'a.yaml', 'a.json', 'a.toml', 'server.properties', 'a.conf', 'a.cfg', 'README.md'] as $name) {
        expect($types->kindFor($name))->toBe(AttachmentKind::Text, $name);
    }
    foreach (['a.png', 'a.jpg', 'a.webp', 'a.gif'] as $name) {
        expect($types->kindFor($name))->toBe(AttachmentKind::Image, $name);
    }
    expect($types->kindFor('world.zip'))->toBe(AttachmentKind::Zip);
});

test('test_refuses_other_extensions', function () {
    $types = new AttachmentTypes();

    foreach (['a.exe', 'a.jar', 'a.php', 'a.sh', 'noextension', 'a.txt.exe', 'a.svg'] as $name) {
        expect($types->kindFor($name))->toBeNull($name);
    }
});

test('test_image_mime_must_match_the_extension', function () {
    $types = new AttachmentTypes();

    expect($types->mimeMatches(AttachmentKind::Image, 'a.png', 'image/png'))->toBeTrue()
        ->and($types->mimeMatches(AttachmentKind::Image, 'a.png', 'text/plain'))->toBeFalse()
        ->and($types->mimeMatches(AttachmentKind::Image, 'a.png', 'image/gif'))->toBeFalse()
        ->and($types->mimeMatches(AttachmentKind::Text, 'a.txt', 'application/x-dosexec'))->toBeFalse()
        ->and($types->mimeMatches(AttachmentKind::Zip, 'a.zip', 'application/zip'))->toBeTrue();
});
