<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Detection\DetectionRules;
use MinePilot\Detection\Dto\EggFacts;
use MinePilot\Enums\ServerSoftware;

function eggFacts(string $name = '', string $startup = ''): EggFacts
{
    return new EggFacts(1, $name, ['minecraft'], [], $startup);
}

test('test_purpur_wins_over_paper_and_spigot_files', function () {
    $present = ['purpur.yml', 'config/paper-global.yml', 'spigot.yml'];

    expect((new DetectionRules())->match(eggFacts(), fn (string $p): bool => in_array($p, $present, true)))->toBe(ServerSoftware::Purpur);
});

test('test_neoforge_wins_over_forge_by_egg_name', function () {
    expect((new DetectionRules())->match(eggFacts('NeoForge Minecraft'), fn (): bool => false))->toBe(ServerSoftware::NeoForge)
        ->and((new DetectionRules())->match(eggFacts('Forge Minecraft'), fn (): bool => false))->toBe(ServerSoftware::Forge);
});

test('test_bungeecord_needs_config_yml_and_modules_together', function () {
    $rules = new DetectionRules();

    expect($rules->match(eggFacts(), fn (string $p): bool => $p === 'config.yml'))->toBe(ServerSoftware::Unknown)
        ->and($rules->match(eggFacts(), fn (string $p): bool => in_array($p, ['config.yml', 'modules'], true)))->toBe(ServerSoftware::BungeeCord);
});

test('test_lone_server_properties_means_vanilla_and_nothing_means_unknown', function () {
    $rules = new DetectionRules();

    expect($rules->match(eggFacts(), fn (string $p): bool => $p === 'server.properties'))->toBe(ServerSoftware::Vanilla)
        ->and($rules->match(eggFacts('Some App'), fn (): bool => false))->toBe(ServerSoftware::Unknown);
});

test('test_every_supported_software_has_a_rule_and_a_prompt_file', function () {
    $covered = array_map(fn ($r) => $r->software, (new DetectionRules())->all());

    foreach (ServerSoftware::cases() as $software) {
        if ($software->isSupported()) {
            expect($covered)->toContain($software);
        }
        expect(is_file(dirname(__DIR__, 3).'/resources/prompts/software/'.$software->promptName().'.md'))->toBeTrue();
    }
});
