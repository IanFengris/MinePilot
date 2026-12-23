<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\App\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use MinePilot\Connections\ConnectionCard;
use MinePilot\Connections\ConnectionService;
use MinePilot\Filament\App\Actions\ConnectionActions;

/**
 * "AI Connections" page of the app panel: one card per provider with Connect, Test, Disconnect and Set default.
 * Holds view state only. Credentials are never stored in a Livewire property or rendered back.
 */
final class AiConnections extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-plug-connected';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'ai-connections';

    protected string $view = 'minepilot::filament.ai-connections';

    /**
     * Sign-in address for the open ChatGPT modal. Not a secret (the PKCE verifier stays in the server
     * cache) but it becomes an href, so #[Locked] stops the browser from writing it.
     * Note: a key typed into the Connect modal lives in that modal's Livewire state until it is
     * submitted (unavoidable with Filament forms) and is dropped when the modal closes; it is never
     * prefilled, stored in a property of this page or rendered back.
     */
    #[Locked]
    public ?string $chatgptAuthUrl = null;

    private ConnectionService $connections;

    private ConnectionActions $actions;

    /** Livewire method injection (plan 2.2 allows app() style resolution in boot()). */
    public function boot(ConnectionService $connections, ConnectionActions $actions): void
    {
        $this->connections = $connections;
        $this->actions = $actions;
    }

    public function getTitle(): string|Htmlable
    {
        return trans('minepilot::connections.page.title');
    }

    public static function getNavigationLabel(): string
    {
        return trans('minepilot::connections.page.title');
    }

    /** @return list<ConnectionCard> */
    public function getCards(): array
    {
        return $this->connections->cards($this->currentUser());
    }

    public function connectAction(): Action
    {
        return $this->actions->connect($this->currentUser(...));
    }

    public function testAction(): Action
    {
        return $this->actions->test($this->currentUser(...));
    }

    public function disconnectAction(): Action
    {
        return $this->actions->disconnect($this->currentUser(...));
    }

    public function setDefaultAction(): Action
    {
        return $this->actions->setDefault($this->currentUser(...));
    }

    public function chatgptSignInAction(): Action
    {
        return $this->actions->chatgptSignIn($this->currentUser(...));
    }

    public function chatgptImportAction(): Action
    {
        return $this->actions->chatgptImport($this->currentUser(...));
    }

    /** SECURITY: the user always comes from the session, never from request input. */
    private function currentUser(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }
}
