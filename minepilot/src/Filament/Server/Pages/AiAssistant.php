<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Pages;

use App\Traits\Filament\BlockAccessInConflict;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The per-server "AI Assistant" page (server panel). Empty shell for now;
 * MC-24 mounts the chat component. Never holds business state.
 */
final class AiAssistant extends Page
{
    // Refuses access while the server is installing, suspended, restoring or transferring.
    use BlockAccessInConflict;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-robot';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'ai-assistant';

    protected string $view = 'minepilot::filament.ai-assistant';

    // TODO(MC-05): replace default access with AccessGuard::assertCanUse() + Minecraft egg check.

    public function getTitle(): string|Htmlable
    {
        return trans('minepilot::chat.page.title');
    }

    public static function getNavigationLabel(): string
    {
        return trans('minepilot::chat.page.title');
    }
}
