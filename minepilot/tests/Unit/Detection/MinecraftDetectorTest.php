<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\Edition;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Tests\Unit\Detection\DetectionFixtures;
use MinePilot\Tests\Unit\Detection\InMemoryEggMappingStore;

dataset('software_trees', fn () => array_map(fn (string $n) => [ServerSoftware::from($n)], DetectionFixtures::softwareNames()));

test('test_detects_software_from_its_fixture_file_tree', function (ServerSoftware $software) {
    static $id = 1000;
    $detected = DetectionFixtures::detector(DetectionFixtures::tree($software))->detect(DetectionFixtures::server(++$id), true);

    expect($detected->software)->toBe($software)
        ->and($detected->edition)->toBe($software->edition());
})->with('software_trees');

test('test_detects_software_from_egg_name_without_any_file_access', function () {
    $detected = DetectionFixtures::detector(new MinePilot\Tests\Fakes\FakeServerGateway())
        ->detect(DetectionFixtures::server(2001, 'Paper'), false);

    expect($detected->software)->toBe(ServerSoftware::Paper)->and($detected->edition)->toBe(Edition::Java);
});

test('test_detects_software_from_the_egg_startup_commands_when_the_server_has_none', function () {
    $server = DetectionFixtures::server(2101)->forceFill(['startup' => '']);
    $server->egg->forceFill(['startup_commands' => ['Default' => 'java -jar server.jar', 'Purpur' => 'java -jar purpur.jar']]);

    $detected = DetectionFixtures::detector(new MinePilot\Tests\Fakes\FakeServerGateway())->detect($server, false);

    expect($detected->software)->toBe(ServerSoftware::Purpur);
});

test('test_private_file_data_is_hidden_unless_caller_may_read_files', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Paper)->put('version_history.json', '{"currentVersion":"1.21.4-123-abc (MC: 1.21.4)"}');
    $detector = DetectionFixtures::detector($gateway);
    $server = DetectionFixtures::server(2002);

    $without = $detector->detect($server, false);
    $with = $detector->detect($server, true);

    expect($without->properties)->toBe([])->and($without->mcVersion)->toBeNull()
        ->and($with->mcVersion)->toBe('1.21.4')
        ->and($with->properties)->toBe(['motd' => 'Hello', 'level-name' => 'world', 'max-players' => '20'])
        ->and($with->properties)->not->toHaveKey('rcon.password');
});

test('test_version_from_startup_variable_is_public', function () {
    $detector = DetectionFixtures::detector(DetectionFixtures::tree(ServerSoftware::Paper));

    $detected = $detector->detect(DetectionFixtures::server(2003, 'Generic', ['MINECRAFT_VERSION' => '1.20.6']), false);

    expect($detected->mcVersion)->toBe('1.20.6');
});

test('test_latest_is_not_treated_as_a_version', function () {
    $detected = DetectionFixtures::detector(DetectionFixtures::tree(ServerSoftware::Vanilla))
        ->detect(DetectionFixtures::server(2004, 'Generic', ['VERSION' => 'latest']), true);

    expect($detected->mcVersion)->toBeNull();
});

test('test_creates_enabled_mapping_for_minecraft_and_disabled_for_unknown', function () {
    $store = new InMemoryEggMappingStore();

    DetectionFixtures::detector(DetectionFixtures::tree(ServerSoftware::Paper), $store)->detect(DetectionFixtures::server(2005), false);
    DetectionFixtures::detector(DetectionFixtures::tree(ServerSoftware::Unknown), $store)->detect(DetectionFixtures::server(2006), false);

    expect($store->mappings[2005]->enabled)->toBeTrue()
        ->and($store->mappings[2005]->detected_automatically)->toBeTrue()
        ->and($store->mappings[2006]->software)->toBe(ServerSoftware::Unknown)
        ->and($store->mappings[2006]->enabled)->toBeFalse();
});

test('test_admin_mapping_wins_over_automatic_detection', function () {
    $store = new InMemoryEggMappingStore();
    $store->mappings[2007] = DetectionFixtures::mapping(2007, ServerSoftware::Purpur, true, false);

    $detected = DetectionFixtures::detector(DetectionFixtures::tree(ServerSoftware::Paper), $store)->detect(DetectionFixtures::server(2007), false);

    expect($detected->software)->toBe(ServerSoftware::Purpur);
});

test('test_result_is_cached_between_calls', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Paper);
    $detector = DetectionFixtures::detector($gateway);
    $server = DetectionFixtures::server(2008);

    $detector->detect($server, false);
    $gateway->files = [];
    $gateway->directories = [];

    expect($detector->detect($server, false)->software)->toBe(ServerSoftware::Paper);

    $detector->forget($server);
    expect($detector->detect($server, false)->software)->toBe(ServerSoftware::Unknown);
});

test('test_every_folder_is_listed_at_most_once_per_detection', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Unknown);

    DetectionFixtures::detector($gateway)->detect(DetectionFixtures::server(2009), true);

    expect($gateway->listLog)->toBe(array_values(array_unique($gateway->listLog)))
        ->and(count($gateway->listLog))->toBeLessThanOrEqual(6);
});

test('test_detection_works_with_root_relative_paths_against_the_real_path_guard', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Fabric);

    expect(DetectionFixtures::detector($gateway)->detect(DetectionFixtures::server(2010), true)->software)->toBe(ServerSoftware::Fabric)
        ->and($gateway->listLog)->toContain('');
});

test('test_automatic_unknown_mapping_is_upgraded_when_software_is_recognised_later', function () {
    $store = new InMemoryEggMappingStore();
    $server = DetectionFixtures::server(2011);

    $early = DetectionFixtures::detector(new MinePilot\Tests\Fakes\FakeServerGateway(), $store);
    $early->detect($server, false);
    expect($store->mappings[2011]->software)->toBe(ServerSoftware::Unknown)->and($store->mappings[2011]->enabled)->toBeFalse();

    $later = DetectionFixtures::detector(DetectionFixtures::tree(ServerSoftware::Paper), $store);
    $later->forget($server);
    $later->detect($server, false);

    expect($store->mappings[2011]->software)->toBe(ServerSoftware::Paper)->and($store->mappings[2011]->enabled)->toBeTrue();
});

test('test_admin_mapping_is_never_upgraded', function () {
    $store = new InMemoryEggMappingStore();
    $store->mappings[2012] = DetectionFixtures::mapping(2012, ServerSoftware::Unknown, false, false);

    DetectionFixtures::detector(DetectionFixtures::tree(ServerSoftware::Paper), $store)->detect(DetectionFixtures::server(2012), false);

    expect($store->mappings[2012]->enabled)->toBeFalse()->and($store->mappings[2012]->software)->toBe(ServerSoftware::Unknown);
});

test('test_egg_metadata_alone_creates_the_mapping_without_file_access', function () {
    $store = new InMemoryEggMappingStore();

    $resolver = new MinePilot\Detection\MinecraftEnabledResolver($store, DetectionFixtures::detector(new MinePilot\Tests\Fakes\FakeServerGateway(), $store));

    expect($resolver->isEnabled(DetectionFixtures::server(2013, 'Paper')))->toBeTrue()
        ->and($store->mappings[2013]->detected_automatically)->toBeTrue()
        ->and($resolver->isEnabled(DetectionFixtures::server(2014, 'Some Game')))->toBeFalse();
});

test('test_files_of_one_server_never_enable_a_non_minecraft_egg', function (array $files) {
    $store = new InMemoryEggMappingStore();
    $gateway = new MinePilot\Tests\Fakes\FakeServerGateway();
    foreach ($files as $file) {
        $gateway->put($file, 'x');
    }

    DetectionFixtures::detector($gateway, $store)->detect(DetectionFixtures::server(2020, 'NodeJS Bot'), false);

    expect($store->mappings[2020]->enabled)->toBeFalse();
})->with([[['config.yml', 'modules/ping.js']], [['spigot.yml']]]);

test('test_the_startup_and_image_of_one_server_never_enable_a_non_minecraft_egg', function () {
    $store = new InMemoryEggMappingStore();
    $server = DetectionFixtures::server(2022, 'Generic Java')->forceFill(['startup' => 'java -jar paper.jar', 'image' => 'minecraft:latest']);

    DetectionFixtures::detector(new MinePilot\Tests\Fakes\FakeServerGateway(), $store)->detect($server, false);

    expect($store->mappings[2022]->enabled)->toBeFalse();
});

test('test_a_new_egg_is_not_judged_by_the_cached_result_of_the_old_one', function () {
    $store = new InMemoryEggMappingStore();
    $detector = DetectionFixtures::detector(new MinePilot\Tests\Fakes\FakeServerGateway(), $store);

    $detector->detect(DetectionFixtures::server(2021, 'Paper', [], 3001), false);
    $detector->detect(DetectionFixtures::server(2021, 'Velocity', [], 3002), false);

    expect($store->mappings[3002]->software)->toBe(ServerSoftware::Velocity);
});

test('test_the_version_that_runs_beats_a_changed_startup_variable', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Paper)->put('version_history.json', '{"currentVersion":"1.20.4-1-abc (MC: 1.20.4)"}');
    $detector = DetectionFixtures::detector($gateway);
    $server = DetectionFixtures::server(2050, 'Generic', ['MINECRAFT_VERSION' => '1.21.4']);

    expect($detector->detect($server, true)->mcVersion)->toBe('1.20.4')
        ->and($detector->detect($server, false)->mcVersion)->toBe('1.21.4'); // the history is a private file
});

test('test_an_egg_that_is_only_called_vanilla_is_not_a_minecraft_egg', function () {
    $store = new InMemoryEggMappingStore();
    DetectionFixtures::detector(new MinePilot\Tests\Fakes\FakeServerGateway(), $store)->detect(DetectionFixtures::server(2051, 'Terraria Vanilla'), false);

    expect($store->mappings[2051]->enabled)->toBeFalse();
});

test('test_a_guess_made_while_the_node_was_down_is_soon_replaced', function () {
    $gateway = DetectionFixtures::tree(ServerSoftware::Spigot);
    $detector = DetectionFixtures::detector($gateway);
    $server = DetectionFixtures::server(2060, 'Generic');

    $gateway->failLists = true;
    expect($detector->detect($server, true)->software)->toBe(ServerSoftware::Unknown);

    $gateway->failLists = false;
    $this->travel(2)->minutes();
    expect($detector->detect($server, true)->software)->toBe(ServerSoftware::Spigot);

    // A complete result stays for the whole time.
    $gateway->files = [];
    $gateway->directories = [];
    $this->travel(2)->minutes();
    expect($detector->detect($server, true)->software)->toBe(ServerSoftware::Spigot);
});
