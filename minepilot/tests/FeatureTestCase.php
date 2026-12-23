<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests;

use App\Tests\Integration\IntegrationTestCase;
use MinePilot\Providers\MinePilotServiceProvider;

/**
 * Base class for MinePilot feature tests that need the database and Pelican's
 * test models (users, servers, subusers). Mirrors tests/TestCase.php and also
 * runs the plugin migrations. Never touches a real AI or Wings.
 */
abstract class FeatureTestCase extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $root = dirname(__DIR__);

        config()->set('minepilot', require $root . '/config/minepilot.php');

        $this->app->make('translator')->addNamespace('minepilot', $root . '/lang');
        $this->app->make('view')->addNamespace('minepilot', $root . '/resources/views');

        $this->app->register(MinePilotServiceProvider::class);
        \Illuminate\Support\Facades\Http::preventStrayRequests(); // a test must never depend on the real internet

        $this->artisan('migrate', ['--path' => $root . '/database/migrations', '--realpath' => true]);
    }
}
