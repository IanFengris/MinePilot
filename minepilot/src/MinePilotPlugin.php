<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot;

use App\Contracts\Plugins\HasPluginSettings;
use App\Traits\EnvironmentWriterTrait;
use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use MinePilot\Filament\App\Pages\AiConnections;
use MinePilot\Filament\Server\Support\AssistantAssets;

/**
 * Filament plugin entry point: registers MinePilot's pages and resources per
 * panel, the status pill on the server panel, and the admin settings form.
 * Never contains business logic; that lives in the service layers.
 */
final class MinePilotPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    /** Panel that has a tenant (the server) and therefore shows the status pill. */
    private const SERVER_PANEL_ID = 'server';

    private const APP_PANEL_ID = 'app';

    public function getId(): string
    {
        return 'minepilot';
    }

    public function register(Panel $panel): void
    {
        $id = str($panel->getId())->title();

        $panel->discoverPages(
            plugin_path($this->getId(), "src/Filament/$id/Pages"),
            "MinePilot\\Filament\\$id\\Pages",
        );
        $panel->discoverResources(
            plugin_path($this->getId(), "src/Filament/$id/Resources"),
            "MinePilot\\Filament\\$id\\Resources",
        );

        // Pelican's app panel has no navigation, so the user menu is the way to the AI Connections page.
        if (in_array($panel->getId(), [self::APP_PANEL_ID, self::SERVER_PANEL_ID], true)) {
            $panel->userMenuItems([
                Action::make('minepilotAiConnections')
                    ->label(fn (): string => trans('minepilot::connections.page.title'))
                    ->icon('tabler-plug-connected')
                    ->url(fn (): string => AiConnections::getUrl(panel: self::APP_PANEL_ID)),
            ]);
        }

        // Every panel: the status pill, the diff of the change history and the connection cards use these rules.
        $panel->renderHook(
            PanelsRenderHook::STYLES_AFTER,
            fn (): string => (new AssistantAssets())->styleTag(),
        );

        if ($panel->getId() === self::SERVER_PANEL_ID) {
            // Livewire component alias is registered in MinePilotServiceProvider::boot().
            // CONTENT_START renders inside <main> for the sidebar AND the top layout; TOPBAR_END is
            // missing under Pelican's default sidebar layout (no topbar), so it is not used.
            $panel->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): string => Blade::render("@livewire('minepilot-status-pill')"),
            );
        }
    }

    public function boot(Panel $panel): void
    {
        // Nothing to do at runtime yet.
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettingsFormData(): array
    {
        return [
            'chatgpt_plan_login' => (bool) config('minepilot.chatgpt_plan_login'),
            'allow_private_ollama' => (bool) config('minepilot.allow_private_ollama'),
            'searxng_url' => (string) config('minepilot.searxng_url', ''),
        ];
    }

    /**
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public function getSettingsForm(): array
    {
        return [
            Toggle::make('chatgpt_plan_login')
                ->label(trans('minepilot::admin.settings.chatgpt_plan_login'))
                ->helperText(trans('minepilot::admin.settings.chatgpt_plan_login_help')),
            Toggle::make('allow_private_ollama')
                ->label(trans('minepilot::admin.settings.allow_private_ollama'))
                ->helperText(trans('minepilot::admin.settings.allow_private_ollama_help')),
            TextInput::make('searxng_url')
                ->label(trans('minepilot::admin.settings.searxng_url'))
                ->helperText(trans('minepilot::admin.settings.searxng_url_help'))
                ->url(),
        ];
    }

    /**
     * @param  array<mixed, mixed>  $data
     */
    public function saveSettings(array $data): void
    {
        $this->writeToEnvironment([
            'MINEPILOT_CHATGPT_PLAN_LOGIN' => empty($data['chatgpt_plan_login']) ? 'false' : 'true',
            'MINEPILOT_ALLOW_PRIVATE_OLLAMA' => empty($data['allow_private_ollama']) ? 'false' : 'true',
            'MINEPILOT_SEARXNG_URL' => (string) ($data['searxng_url'] ?? ''),
        ]);
        Artisan::call('queue:restart'); // workers keep the old settings (also a switched-off permission) until they restart
    }
}
