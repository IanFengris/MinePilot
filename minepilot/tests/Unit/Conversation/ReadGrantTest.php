<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use MinePilot\Conversation\ReadGrant;

function grantFor(string ...$paths): ReadGrant
{
    return new ReadGrant(array_values($paths), CarbonImmutable::parse('2026-01-01T00:00:00Z'));
}

test('test_grant_on_folder_covers_children', function () {
    $grant = grantFor('/plugins');

    expect($grant->covers('/plugins'))->toBeTrue()
        ->and($grant->covers('/plugins/Essentials/config.yml'))->toBeTrue()
        ->and($grant->covers('plugins/Essentials/config.yml'))->toBeTrue();
});

test('test_grant_does_not_cover_siblings_with_same_prefix', function () {
    expect(grantFor('/plugins')->covers('/plugins2/x.yml'))->toBeFalse()
        ->and(grantFor('/plugins')->covers('/server.properties'))->toBeFalse();
});

test('test_grant_on_file_covers_only_that_file', function () {
    $grant = grantFor('/server.properties');

    expect($grant->covers('/server.properties'))->toBeTrue()
        ->and($grant->covers('/server.properties.bak'))->toBeFalse();
});

test('test_traversal_never_matches_a_grant', function () {
    expect(grantFor('/plugins')->covers('/plugins/../server.properties'))->toBeFalse()
        ->and(grantFor('/plugins')->covers("/plugins/a\0"))->toBeFalse();
});

test('test_root_grant_covers_everything', function () {
    expect(grantFor('/')->covers('/anything/at/all.txt'))->toBeTrue();
});

test('test_read_grant_round_trips', function () {
    $copy = ReadGrant::fromArray(grantFor('/a', '/b')->toArray());

    expect($copy->paths)->toBe(['/a', '/b'])
        ->and($copy->grantedAt->toIso8601String())->toBe('2026-01-01T00:00:00+00:00');
});
