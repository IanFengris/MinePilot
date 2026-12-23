<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Providers;

use App\Http\Middleware\TrackUserSession;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as BaseRouteServiceProvider;
use Illuminate\Support\Facades\Route;
use MinePilot\Http\Middleware\EnforceTwoFactor;

/**
 * Loads routes/web.php under /minepilot. Pelican auto-registers every class in src/Providers.
 * Middleware: "web" (session, CSRF), "auth.session" (password changes end the session) and Pelican's
 * TrackUserSession (signs out revoked devices) and two-factor rule; panels add both themselves, plain routes must too.
 */
final class RouteServiceProvider extends BaseRouteServiceProvider
{
    private const PREFIX = 'minepilot';
    private const NAME_PREFIX = 'minepilot.';
    private const MIDDLEWARE = ['web', 'auth.session', TrackUserSession::class.':web', EnforceTwoFactor::class];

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
