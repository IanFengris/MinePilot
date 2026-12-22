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
use MinePilot\Conversation\StatusReader;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\RunStatus;
use MinePilot\Filament\Server\Support\AssistantAssets;

/**
 * The per-server "AI Assistant" page (server panel). It only mounts the chat component.
 * Never holds business state.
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

    private const BADGE_WAITING = '!';
    private const BADGE_WORKING = '…';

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

    /** The server of the page, handed to the chat component. SECURITY: always the Filament tenant. */
    public function serverId(): int
    {
        $server = Filament::getTenant();
        abort_unless($server instanceof Server, 404);

        return $server->id;
    }

    public function styles(): string
    {
        // Filament renders the page itself, so there is no constructor to inject into.
        return app(AssistantAssets::class)->styles();
    }

    /** "!" when the AI waits for the user, "…" while it works, nothing otherwise (one cache read). */
    public static function getNavigationBadge(): ?string
    {
        return match (self::currentRunStatus()) {
            RunStatus::WaitingForUser => self::BADGE_WAITING,
            RunStatus::Running, RunStatus::Executing => self::BADGE_WORKING,
            default => null,
        };
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return self::currentRunStatus() === RunStatus::WaitingForUser ? 'warning' : 'gray';
    }

    private static function currentRunStatus(): RunStatus
    {
        $server = Filament::getTenant();
        $userId = auth()->id();

        return $userId === null || ! $server instanceof Server
            ? RunStatus::Idle
            : app(StatusReader::class)->statusFor((int) $userId, $server->id);
    }
}
