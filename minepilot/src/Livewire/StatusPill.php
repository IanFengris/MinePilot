<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire;

use App\Models\Server;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use MinePilot\Access\AccessGuard;
use MinePilot\Conversation\StatusReader;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\RunStatus;
use MinePilot\Filament\Server\Pages\AiAssistant;

/**
 * Status pill (server panel only, rendered at CONTENT_START so it shows in the sidebar and top layouts).
 * Polls itself every config minepilot.status_poll_seconds and is hidden while idle. Read-only: it never
 * creates or changes a conversation. The server id is fixed at mount (locked against client tampering) and
 * access is re-checked on every render (plan rule 9.3).
 */
final class StatusPill extends Component
{
    private const PANEL_ID = 'server';
    private const DEFAULT_POLL_SECONDS = 5;

    #[Locked]
    public int $serverId = 0;

    public function mount(): void
    {
        $tenant = Filament::getTenant();
        $this->serverId = $tenant instanceof Server ? $tenant->id : 0;
    }

    public function render(): View
    {
        $server = $this->usableServer();
        $status = $server === null ? RunStatus::Idle : app(StatusReader::class)->statusFor((int) auth()->id(), $server->id);
        $visible = $server !== null && $status !== RunStatus::Idle;

        return view('minepilot::livewire.status-pill', [
            'pollSeconds' => max(1, (int) config('minepilot.status_poll_seconds', self::DEFAULT_POLL_SECONDS)),
            'text' => $this->textFor($status),
            'failed' => $status === RunStatus::Failed,
            'waiting' => $status === RunStatus::WaitingForUser,
            'url' => $visible ? AiAssistant::getUrl(panel: self::PANEL_ID, tenant: $server) : null,
        ]);
    }

    /** The mounted server when the signed-in user may use the AI on it, else null (pill stays hidden). */
    private function usableServer(): ?Server
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->serverId === 0) {
            return null;
        }

        $server = $user->accessibleServers()->whereKey($this->serverId)->first();

        return $server instanceof Server && app(AccessGuard::class)->can($user, $server, AiPermission::Use) ? $server : null;
    }

    private function textFor(RunStatus $status): string
    {
        return match ($status) {
            RunStatus::Idle => '',
            RunStatus::WaitingForUser => trans('minepilot::chat.pill.needs_approval'),
            RunStatus::Failed => trans('minepilot::chat.pill.failed'),
            default => trans('minepilot::chat.pill.working'),
        };
    }
}
