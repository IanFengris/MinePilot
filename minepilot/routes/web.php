<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use MinePilot\Http\Controllers\AttachmentController;
use MinePilot\Http\Controllers\StatusController;

/*
 * MinePilot web routes. RouteServiceProvider wraps this file in the "web" + "auth.session" middleware and the
 * "minepilot" URL prefix, and names are prefixed "minepilot.". The {server} segment is a numeric server id that
 * every controller must check against the signed-in user's access (plan rule 9.3); it is never trusted.
 */
Route::prefix('servers/{server}')->whereNumber('server')->group(function (): void {
    // MC-23 attachments. The throttle middleware (and so the limit) comes from config.
    Route::post('attachments', [AttachmentController::class, 'store'])
        ->middleware((string) config('minepilot.attachment_upload_throttle'))
        ->name('attachments.store');

    // MC-25 status pill poll
    Route::get('status', [StatusController::class, 'show'])->name('status.show');
});
