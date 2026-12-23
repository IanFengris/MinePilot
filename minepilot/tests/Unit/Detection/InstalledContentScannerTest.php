<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Detection\ContentKind;
use MinePilot\Detection\InstalledContentScanner;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Detection\DetectionFixtures;

function contentScanner(FakeServerGateway $gateway): InstalledContentScanner
{
    return new InstalledContentScanner($gateway, DetectionFixtures::detector($gateway));
}

test('test_scans_plugins_by_file_name_and_data_folder', function () {
    $gateway = (new FakeServerGateway())
        ->put('plugins/WorldEdit-bukkit-7.3.0.jar', 'x')
        ->put('plugins/EssentialsX.jar', 'x')
        ->put('plugins/readme.txt', 'x')
        ->put('plugins/EssentialsX/config.yml', 'x');

    $content = contentScanner($gateway)->scan(DetectionFixtures::server(3001), true, ServerSoftware::Paper);

    expect($content)->toHaveCount(2)
        ->and($content[0]->name)->toBe('EssentialsX')
        ->and($content[0]->version)->toBeNull()
        ->and($content[0]->hasDataFolder)->toBeTrue()
        ->and($content[0]->kind)->toBe(ContentKind::Plugin)
        ->and($content[1]->name)->toBe('WorldEdit-bukkit')
        ->and($content[1]->version)->toBe('7.3.0')
        ->and($content[1]->file)->toBe('plugins/WorldEdit-bukkit-7.3.0.jar');
});

test('test_scans_mods_for_mod_loaders', function () {
    $gateway = (new FakeServerGateway())->put('mods/fabric-api-0.100.0+1.21.jar', 'x');

    $content = contentScanner($gateway)->scan(DetectionFixtures::server(3002), true, ServerSoftware::Fabric);

    expect($content)->toHaveCount(1)->and($content[0]->kind)->toBe(ContentKind::Mod)
        ->and($content[0]->name)->toBe('fabric-api')->and($content[0]->version)->toBe('0.100.0+1.21');
});

test('test_scans_bedrock_behavior_pack_folders', function () {
    $gateway = (new FakeServerGateway())->put('behavior_packs/my_pack/manifest.json', '{}')->put('behavior_packs/notes.txt', 'x');

    $content = contentScanner($gateway)->scan(DetectionFixtures::server(3003), true, ServerSoftware::Bedrock);

    expect($content)->toHaveCount(1)->and($content[0]->kind)->toBe(ContentKind::BehaviorPack)->and($content[0]->name)->toBe('my_pack');
});

test('test_vanilla_and_unknown_have_no_content_and_software_is_detected_when_omitted', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Paper)->put('plugins/A-1.0.jar', 'x');

    expect(contentScanner($gateway)->scan(DetectionFixtures::server(3004), true, ServerSoftware::Vanilla))->toBe([])
        ->and(contentScanner($gateway)->scan(DetectionFixtures::server(3005), true))->toHaveCount(1);
});

test('test_without_read_permission_no_file_names_are_returned', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Paper)->put('plugins/A-1.0.jar', 'x');

    expect(contentScanner($gateway)->scan(DetectionFixtures::server(3006), false))->toBe([])
        ->and(contentScanner($gateway)->scan(DetectionFixtures::server(3007), false, ServerSoftware::Paper))->toBe([]);
});

test('test_missing_content_folder_gives_an_empty_list', function () {
    expect(contentScanner(new FakeServerGateway())->scan(DetectionFixtures::server(3008), true, ServerSoftware::Paper))->toBe([]);
});

test('test_an_unreachable_node_is_not_an_empty_server', function () {
    $gateway = new FakeServerGateway();
    $gateway->failLists = true;

    expect(fn () => contentScanner($gateway)->scan(DetectionFixtures::server(3009), true, ServerSoftware::Paper))
        ->toThrow(GatewayFailure::class);
});
