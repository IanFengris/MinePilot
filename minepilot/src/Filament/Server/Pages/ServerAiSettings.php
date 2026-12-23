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
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use MinePilot\Access\AccessGuard;
use MinePilot\Backups\RetentionService;
use MinePilot\Exceptions\AccessDenied;

/**
 * Per-server backup and rollback settings, for the server owner only. Owners tune retention, storage and
 * extra backups; there is deliberately no field that disables file snapshots.
 */
final class ServerAiSettings extends Page implements HasSchemas
{
    use BlockAccessInConflict {
        canAccess as private canAccessOutsideConflict;
    }
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-settings';

    protected static ?int $navigationSort = 22;

    protected static ?string $slug = 'ai-settings';

    protected string $view = 'minepilot::filament.server-ai-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    private RetentionService $retention;

    private AccessGuard $access;

    public function boot(RetentionService $retention, AccessGuard $access): void
    {
        $this->retention = $retention;
        $this->access = $access;
    }

    public static function canAccess(): bool
    {
        if (! self::canAccessOutsideConflict()) {
            return false;
        }

        $user = auth()->user();
        $server = Filament::getTenant();

        // Static Filament hook: constructor injection is impossible here.
        return $user instanceof User && $server instanceof Server
            && $server->owner_id === $user->id
            && app(AccessGuard::class)->isMinecraft($server);
    }

    public function getTitle(): string|Htmlable
    {
        return trans('minepilot::history.page.settings_title');
    }

    public static function getNavigationLabel(): string
    {
        return trans('minepilot::history.page.settings_title');
    }

    public function mount(): void
    {
        $this->assertOwner();
        $settings = $this->retention->settingsFor($this->server()->id);

        $this->form->fill([
            'snapshot_retention_days' => $settings->snapshot_retention_days,
            'snapshot_max_mb' => $settings->snapshot_max_mb,
            'full_backup_before_major' => $settings->full_backup_before_major,
            'auto_rollback' => $settings->auto_rollback,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make(__('minepilot::history.settings.retention_section'))
                ->description(__('minepilot::history.settings.snapshot_always'))
                ->schema([
                    TextInput::make('snapshot_retention_days')
                        ->label(__('minepilot::history.settings.retention_days'))
                        ->helperText(__('minepilot::history.settings.retention_days_help'))
                        ->numeric()->integer()->required()->minValue(1)
                        ->maxValue((int) config('minepilot.snapshot_retention_days_max')),
                    TextInput::make('snapshot_max_mb')
                        ->label(__('minepilot::history.settings.max_mb'))
                        ->helperText(__('minepilot::history.settings.max_mb_help'))
                        ->numeric()->integer()->required()->minValue(1)
                        ->maxValue((int) config('minepilot.snapshot_max_mb_max')),
                ]),
            Section::make(__('minepilot::history.settings.backups_section'))->schema([
                Toggle::make('full_backup_before_major')
                    ->label(__('minepilot::history.settings.full_backup'))
                    ->helperText(__('minepilot::history.settings.full_backup_help')),
                Toggle::make('auto_rollback')
                    ->label(__('minepilot::history.settings.auto_rollback'))
                    ->helperText(__('minepilot::history.settings.auto_rollback_help')),
            ]),
        ]);
    }

    public function save(): void
    {
        // SECURITY: Livewire actions can be called directly, so the owner check is repeated here.
        $this->assertOwner();
        $data = $this->form->getState();

        // Only these known keys are written, so no request field can reach another column.
        $this->retention->settingsFor($this->server()->id)->update([
            'snapshot_retention_days' => (int) $data['snapshot_retention_days'],
            'snapshot_max_mb' => (int) $data['snapshot_max_mb'],
            'full_backup_before_major' => (bool) $data['full_backup_before_major'],
            'auto_rollback' => (bool) $data['auto_rollback'],
        ]);

        Notification::make()->title(__('minepilot::history.settings.saved'))->success()->send();
    }

    private function assertOwner(): void
    {
        $user = Filament::auth()->user();
        if (! $user instanceof User || $this->server()->owner_id !== $user->id || ! $this->access->isMinecraft($this->server())) {
            throw new AccessDenied();
        }
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }
}
