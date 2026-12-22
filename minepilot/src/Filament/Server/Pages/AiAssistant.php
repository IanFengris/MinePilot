<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Pages;

use App\Models\Server;
use App\Models\User;
use App\Traits\Filament\BlockAccessInConflict;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use MinePilot\Access\AccessGuard;
use MinePilot\Enums\AiPermission;

/**
 * The per-server "AI Assistant" page (server panel). Empty shell for now;
 * MC-24 mounts the chat component. Never holds business state.
 */
final class AiAssistant extends Page
{
    // Refuses access while the server is installing, suspended, restoring or transferring.
    use BlockAccessInConflict {
        canAccess as private canAccessOutsideConflict;
    }

    protected static string|BackedEnum|null $navigationIcon = 'tabler-robot';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'ai-assistant';

    protected string $view = 'minepilot::filament.ai-assistant';

    /**
     * Hides the page (and its navigation item) unless the server is a Minecraft server
     * and the user holds minepilot.use plus the native permission.
     */
    public static function canAccess(): bool
    {
        if (! self::canAccessOutsideConflict()) {
            return false;
        }

        $user = auth()->user();
        // SECURITY: the server is always the Filament tenant, never request input.
        $server = Filament::getTenant();

        if (! $user instanceof User || ! $server instanceof Server) {
            return false;
        }

        // Static Filament hook: constructor injection is impossible here.
        return app(AccessGuard::class)->can($user, $server, AiPermission::Use);
    }

    public function getTitle(): string|Htmlable
    {
        return trans('minepilot::chat.page.title');
    }

    public static function getNavigationLabel(): string
    {
        return trans('minepilot::chat.page.title');
    }
}
