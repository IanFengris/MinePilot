<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire;

use App\Models\Server;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use MinePilot\Chat\ChatService;
use MinePilot\Enums\ChatMode;
use MinePilot\Filament\Server\Support\AssistantAssets;
use MinePilot\Filament\Server\Support\AssistantContext;
use MinePilot\Filament\Server\Support\AssistantViewBuilder;
use MinePilot\Filament\Server\Support\ConversationChanges;
use MinePilot\Filament\Server\Support\ServerFileBrowser;
use MinePilot\Livewire\Concerns\AnswersCards;
use MinePilot\Livewire\Concerns\GuardsActions;
use MinePilot\Livewire\Concerns\ManagesComposer;
use MinePilot\Livewire\Concerns\ManagesPanels;

/**
 * The chat of the AI Assistant page. Holds view state only; the conversation is read through ChatService on
 * every render, so leaving and returning shows the same thing. SECURITY: no conversation data, plan or
 * credential may ever become a public property, because those are sent to the browser.
 */
final class AssistantChat extends Component
{
    use AnswersCards;
    use GuardsActions;
    use ManagesComposer;
    use ManagesPanels;

    #[Locked]
    public int $serverId = 0;

    public string $draft = '';

    /** @var list<string> */
    #[Locked]
    public array $uploadIds = [];

    /** @var array<string, string> attachment id => file name, for the chips */
    #[Locked]
    public array $uploadNames = [];

    public bool $dashboardOpen = false;

    public bool $summaryOpen = false;

    public bool $previewOpen = false;

    public bool $pickerOpen = false;

    #[Locked]
    public string $pickerPath = '';

    private ChatService $chat;

    private AssistantContext $context;

    private AssistantViewBuilder $views;

    private ServerFileBrowser $files;

    private ConversationChanges $changes;

    private AssistantAssets $assets;

    public function boot(
        ChatService $chat,
        AssistantContext $context,
        AssistantViewBuilder $views,
        ServerFileBrowser $files,
        ConversationChanges $changes,
        AssistantAssets $assets,
    ): void {
        $this->chat = $chat;
        $this->context = $context;
        $this->views = $views;
        $this->files = $files;
        $this->changes = $changes;
        $this->assets = $assets;
    }

    public function mount(int $serverId): void
    {
        $this->context->server($serverId); // 404 for a server the user cannot access.
        $this->serverId = $serverId;
    }

    public function setMode(string $mode): void
    {
        $chatMode = ChatMode::tryFrom($mode);
        if ($chatMode !== null) {
            $this->guard(fn (User $u, Server $s) => $this->chat->setMode($u, $s, $chatMode));
        }
    }

    public function setModel(string $selection): void
    {
        $this->guard(fn (User $u, Server $s) => $this->chat->setModel($u, $s, $selection));
    }

    public function stop(): void
    {
        $this->guard(fn (User $u, Server $s) => $this->chat->stop($u, $s));
    }

    public function newConversation(): void
    {
        $this->guard(function (User $user, Server $server): void {
            $this->chat->newConversation($user, $server);
            $this->reset('draft', 'uploadIds', 'uploadNames');
            $this->closeDialogs();
        });
    }

    public function compactNow(): void
    {
        if ($this->guard(fn (User $u, Server $s) => $this->chat->compactNow($u, $s))) {
            Notification::make()->info()->title(__('minepilot::assistant.notifications.compact_started'))->send();
        }
    }

    public function render(): View
    {
        $user = $this->context->user();
        $server = $this->context->server($this->serverId);
        $page = $this->views->build($user, $server);

        return view('minepilot::livewire.assistant-chat', [
            'page' => $page,
            'changes' => $this->dashboardOpen && $page->state !== null ? $this->changes->for($page->state, $user, $server) : [],
            'previewItems' => $this->previewItems(),
            'pickerEntries' => $this->pickerEntries(),
            'pickerParent' => $this->files->parent($this->pickerPath),
            'uploadUrl' => $this->assets->uploadUrl($this->serverId),
            'pollMs' => (int) config('minepilot.poll_interval_ms'),
        ]);
    }
}
