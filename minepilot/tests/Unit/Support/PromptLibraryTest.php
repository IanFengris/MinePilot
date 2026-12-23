<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Support\PromptLibrary;

test('test_loads_and_caches_prompt_files', function () {
    $dir = sys_get_temp_dir().'/minepilot_prompts_'.bin2hex(random_bytes(4));
    mkdir($dir.'/software', 0777, true);
    file_put_contents($dir.'/main.md', 'hello');
    file_put_contents($dir.'/software/paper.md', 'paper');

    $library = new PromptLibrary($dir);

    expect($library->get('main'))->toBe('hello')
        ->and($library->get('software/paper'))->toBe('paper');

    file_put_contents($dir.'/main.md', 'changed');
    expect($library->get('main'))->toBe('hello');
});

test('test_rejects_traversal_and_unknown_names', function () {
    $library = new PromptLibrary(sys_get_temp_dir());

    expect(fn () => $library->get('../secret'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $library->get('main.md'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $library->get('does_not_exist_xyz'))->toThrow(RuntimeException::class);
});
