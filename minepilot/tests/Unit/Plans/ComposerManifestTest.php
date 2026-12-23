<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Review R-2 B2: sebastian/diff is a dev-only package in Pelican, so the plugin must require it itself.
test('test_plugin_json_requires_every_composer_package_the_code_imports', function () {
    $root = dirname(__DIR__, 3);
    $manifest = json_decode((string) file_get_contents($root . '/plugin.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($manifest['composer_packages'])->toHaveKey('sebastian/diff')->toHaveKey('firebase/php-jwt');

    foreach (['src/Plans/DiffRenderer.php', 'src/Backups/ChangeDiff.php'] as $file) {
        expect((string) file_get_contents($root . '/' . $file))->toContain('SebastianBergmann\\Diff');
    }
});

test('test_every_minepilot_config_key_read_in_plans_backups_and_jobs_is_defined', function () {
    $root = dirname(__DIR__, 3);
    $config = require $root . '/config/minepilot.php';
    $missing = [];

    foreach (['src/Plans', 'src/Backups', 'src/Jobs', 'src/Filament/Server/Pages'] as $folder) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all("/config\\('minepilot\\.([a-z0-9_]+)/", (string) file_get_contents($file->getPathname()), $found);
            foreach ($found[1] as $key) {
                if (! array_key_exists($key, $config)) {
                    $missing[$key] = $file->getFilename();
                }
            }
        }
    }

    expect($missing)->toBe([]);
});
