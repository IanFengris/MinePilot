<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests;

use App\Tests\TestCase as PelicanTestCase;
use MinePilot\Providers\MinePilotServiceProvider;

/**
 * Base class for MinePilot unit tests. Pelican skips plugin loading while
 * running tests (PluginService::loadPlugins returns early under
 * runningUnitTests), so this class wires the plugin up by hand: config,
 * translations, views and the service provider. Never touches a real AI or Wings.
 */
abstract class TestCase extends PelicanTestCase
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
    }
}
