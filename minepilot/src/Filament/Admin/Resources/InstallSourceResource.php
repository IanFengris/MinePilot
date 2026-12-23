<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Admin\Resources;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use MinePilot\Filament\Admin\Resources\InstallSourceResource\Pages\EditInstallSource;
use MinePilot\Filament\Admin\Resources\InstallSourceResource\Pages\ListInstallSources;
use MinePilot\Models\InstallSource;
use MinePilot\Sources\SourceKey;

/**
 * Admin screen where root admins switch content download sources on or off and save the CurseForge API key.
 * The key is stored encrypted (model cast), never shown again and never prefilled.
 */
class InstallSourceResource extends Resource
{
    protected static ?string $model = InstallSource::class;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-download';

    // SECURITY: sources decide where files for servers come from, and the key is a secret.
    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->isRootAdmin();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return (bool) auth()->user()?->isRootAdmin();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return trans('minepilot::sources.resource.navigation_label');
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('minepilot::sources.resource.navigation_group');
    }

    public static function getModelLabel(): string
    {
        return trans('minepilot::sources.resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return trans('minepilot::sources.resource.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Toggle::make('enabled')
                ->label(trans('minepilot::sources.form.enabled'))
                ->helperText(trans('minepilot::sources.form.enabled_help')),
            TextInput::make('api_key')
                ->label(trans('minepilot::sources.form.api_key'))
                ->helperText(trans('minepilot::sources.form.api_key_help'))
                ->password()
                ->revealable()
                ->autocomplete(false)
                ->visible(fn (?InstallSource $record): bool => SourceKey::tryFrom((string) $record?->key)?->needsApiKey() === true)
                ->afterStateHydrated(fn (TextInput $component) => $component->state(null))
                ->dehydrated(fn (?string $state): bool => filled($state)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->label(trans('minepilot::sources.columns.source'))->sortable()
                    ->formatStateUsing(fn (string $state): string => SourceKey::tryFrom($state)?->label() ?? $state),
                IconColumn::make('enabled')->label(trans('minepilot::sources.columns.enabled'))->boolean()->sortable(),
                IconColumn::make('api_key_set')->label(trans('minepilot::sources.columns.api_key_set'))->boolean()
                    ->state(fn (InstallSource $record): ?bool => SourceKey::tryFrom($record->key)?->needsApiKey() === true ? filled($record->api_key) : null),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading(trans('minepilot::sources.empty.heading'))
            ->emptyStateDescription(trans('minepilot::sources.empty.description'));
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListInstallSources::route('/'),
            'edit' => EditInstallSource::route('/{record}/edit'),
        ];
    }
}
