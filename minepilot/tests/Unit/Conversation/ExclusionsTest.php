<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Conversation\Exclusions;

beforeEach(fn () => config(['minepilot.conversation_max_exclusions' => 3]));

test('test_a_plain_path_excludes_itself_and_everything_below_but_not_a_name_prefix', function () {
    $list = ['plugins/Essentials'];

    expect(Exclusions::matches('plugins/Essentials', $list))->toBeTrue()
        ->and(Exclusions::matches('plugins/Essentials/config.yml', $list))->toBeTrue()
        ->and(Exclusions::matches('/plugins//Essentials/x', $list))->toBeTrue()
        ->and(Exclusions::matches('plugins/EssentialsX/config.yml', $list))->toBeFalse()
        ->and(Exclusions::matches('plugins', $list))->toBeFalse();
});

test('test_globs_match_names_and_paths', function () {
    expect(Exclusions::matches('plugins/a/config.yml', ['*.yml']))->toBeTrue()
        ->and(Exclusions::matches('plugins/a/config.json', ['*.yml']))->toBeFalse()
        ->and(Exclusions::matches('world_nether/level.dat', ['world*']))->toBeTrue()
        ->and(Exclusions::matches('config/a/b.toml', ['config/**']))->toBeTrue()
        ->and(Exclusions::matches('config/b.toml', ['config/*']))->toBeTrue()
        ->and(Exclusions::matches('config/a/b.toml', ['config/*.toml']))->toBeFalse()
        ->and(Exclusions::matches('other/b.toml', ['config/**']))->toBeFalse();
});

test('test_text_that_is_not_a_path_never_matches_by_accident', function () {
    expect(Exclusions::matches('plugins/a.yml', ['do not restart the server', '', '/']))->toBeFalse()
        ->and(Exclusions::matches('', ['plugins']))->toBeFalse();
});

test('test_merge_trims_deduplicates_and_caps', function () {
    $merged = Exclusions::merge(['a'], [' a ', 'b', '', 'c', 'd', 'e']);

    expect($merged)->toBe(['a', 'b', 'c']);
});

test('test_below_finds_exclusions_inside_a_folder', function () {
    expect(Exclusions::below('plugins', ['plugins/Essentials'], false))->toBeTrue()
        ->and(Exclusions::below('plugins/Ess', ['plugins/Essentials'], false))->toBeFalse()
        ->and(Exclusions::below('plugins', ['plugins/*/config.yml'], true))->toBeTrue()
        ->and(Exclusions::below('plugins/a', ['plugins/*/config.yml'], true))->toBeTrue()
        ->and(Exclusions::below('world', ['config/**'], true))->toBeFalse()
        ->and(Exclusions::below('config/a', ['config/**'], true))->toBeTrue()
        ->and(Exclusions::below('plugins', ['*.yml'], true))->toBeTrue()
        ->and(Exclusions::below('plugins', ['*.yml'], false))->toBeFalse();
});

test('test_a_full_container_path_excludes_like_a_relative_one', function () {
    expect(Exclusions::matches('plugins/X/a.yml', ['/home/container/plugins/X']))->toBeTrue()
        ->and(Exclusions::matches('plugins/Y/a.yml', ['/home/container/plugins/X']))->toBeFalse()
        ->and(Exclusions::below('plugins', ['/home/container/plugins/X'], false))->toBeTrue();
});

test('test_a_leading_double_star_also_covers_the_server_root', function () {
    expect(Exclusions::matches('secret.yml', ['**/secret.yml']))->toBeTrue()
        ->and(Exclusions::matches('a/b/secret.yml', ['**/secret.yml']))->toBeTrue()
        ->and(Exclusions::matches('config/secret.yml', ['config/**/secret.yml']))->toBeTrue()
        ->and(Exclusions::matches('mysecret.yml', ['**/secret.yml']))->toBeFalse();
});
