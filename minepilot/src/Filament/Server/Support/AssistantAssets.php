<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use Illuminate\Support\Facades\Route;

/** The stylesheet of the page and the address of the upload endpoint. */
final class AssistantAssets
{
    private const STYLESHEET = '/resources/css/minepilot.css';
    private const UPLOAD_ROUTE = 'minepilot.attachments.store';
    private const UPLOAD_PATH = 'minepilot/servers/%d/attachments';

    /** The plugin's own CSS; inlined because plugins have no asset build step. */
    public function styleTag(): string
    {
        return '<style data-minepilot>'.file_get_contents(dirname(__DIR__, 4).self::STYLESHEET).'</style>';
    }

    public function uploadUrl(int $serverId): string
    {
        return Route::has(self::UPLOAD_ROUTE)
            ? route(self::UPLOAD_ROUTE, ['server' => $serverId])
            : url(sprintf(self::UPLOAD_PATH, $serverId));
    }
}
