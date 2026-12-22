<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as BaseRouteServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Loads routes/web.php under /minepilot. Pelican auto-registers every class in src/Providers.
 * Middleware: "web" (session, CSRF) and "auth.session" (Pelican's session login check).
 */
final class RouteServiceProvider extends BaseRouteServiceProvider
{
    private const PREFIX = 'minepilot';
    private const NAME_PREFIX = 'minepilot.';
    private const MIDDLEWARE = ['web', 'auth.session'];

    public function boot(): void
    {
        $this->routes(function (): void {
            Route::middleware(self::MIDDLEWARE)
                ->prefix(self::PREFIX)
                ->name(self::NAME_PREFIX)
                ->group(__DIR__.'/../../routes/web.php');
        });
    }
}
