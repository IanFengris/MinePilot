<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

/*
 * Pest bootstrap. Pelican 1.0.0 uses Pest 4 on top of PHPUnit, so MinePilot
 * does too. Tests run INSIDE a Pelican checkout, with this folder placed at
 * <panel>/plugins/minepilot:
 *
 *   cd <panel> && vendor/bin/pest plugins/minepilot/tests --configuration=phpunit.xml
 *
 * Pelican never loads plugins during tests, so the PSR-4 maps below are added
 * by hand (the plugin loader normally does this for "MinePilot\").
 * See docs/pelican-api-map.md ("Test runner").
 */

use MinePilot\Tests\FeatureTestCase;
use MinePilot\Tests\TestCase;

/** @var Composer\Autoload\ClassLoader $loader */
$loader = require dirname(__DIR__, 3) . '/vendor/autoload.php';
$loader->addPsr4('MinePilot\\Tests\\', __DIR__);
$loader->addPsr4('MinePilot\\', dirname(__DIR__) . '/src');
$loader->addPsr4('Database\\Factories\\', dirname(__DIR__) . '/database/Factories');

pest()->extend(TestCase::class)->in('Unit');
pest()->extend(FeatureTestCase::class)->in('Feature');
