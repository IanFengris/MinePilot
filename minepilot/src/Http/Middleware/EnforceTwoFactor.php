<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Http\Middleware;

use App\Http\Middleware\RequireTwoFactorAuthentication;
use App\Models\User;
use Closure;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Illuminate\Http\Request;

/**
 * Pelican's own rule (RequireTwoFactorAuthentication) for the plain routes, which no panel guards. Answers 403 instead
 * of a redirect, because only scripts call them. Guests pass: the controllers answer 401.
 */
final class EnforceTwoFactor
{
    private const HTTP_FORBIDDEN = 403;

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        abort_if(
            $user instanceof User && RequireTwoFactorAuthentication::isRequiredFor($user) && ! MultiFactorChallenge::make()->hasEnabledProviders($user),
            self::HTTP_FORBIDDEN,
        );

        return $next($request);
    }
}
