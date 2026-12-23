<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Admin\Resources;

use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use MinePilot\Enums\Edition;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Filament\Admin\Resources\EggMappingResource\Pages\EditEggMapping;
use MinePilot\Filament\Admin\Resources\EggMappingResource\Pages\ListEggMappings;
use MinePilot\Models\EggMapping;

/**
 * Admin screen where root admins review and correct which eggs are Minecraft servers.
 * Never touches servers; it only edits EggMapping rows.
 */
class EggMappingResource extends Resource
{
    protected static ?string $model = EggMapping::class;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-robot';

    // SECURITY: the mapping decides where the AI is allowed to work, so only root admins may change it.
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
        return trans('minepilot::detection.resource.navigation_label');
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('minepilot::detection.resource.navigation_group');
    }

    public static function getModelLabel(): string
    {
        return trans('minepilot::detection.resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return trans('minepilot::detection.resource.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('software')
                ->label(trans('minepilot::detection.form.software'))
                ->helperText(trans('minepilot::detection.form.software_help'))
                ->options(self::softwareOptions())
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set, ?string $state) => $set('edition', ServerSoftware::from($state ?? ServerSoftware::Unknown->value)->edition()->value)),
            Select::make('edition')
                ->label(trans('minepilot::detection.form.edition'))
                ->options(self::editionOptions())
                ->required(),
            Toggle::make('enabled')
                ->label(trans('minepilot::detection.form.enabled'))
                ->helperText(trans('minepilot::detection.form.enabled_help')),
            Textarea::make('notes')
                ->label(trans('minepilot::detection.form.notes'))
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('egg.name')->label(trans('minepilot::detection.columns.egg'))->searchable()->sortable(),
                TextColumn::make('software')->label(trans('minepilot::detection.columns.software'))->badge()
                    ->formatStateUsing(fn (ServerSoftware $state): string => $state->label())->sortable(),
                TextColumn::make('edition')->label(trans('minepilot::detection.columns.edition'))
                    ->formatStateUsing(fn (Edition $state): string => $state->label())->sortable(),
                IconColumn::make('enabled')->label(trans('minepilot::detection.columns.enabled'))->boolean()->sortable(),
                IconColumn::make('detected_automatically')->label(trans('minepilot::detection.columns.automatic'))->boolean(),
            ])
            ->filters([
                TernaryFilter::make('enabled')->label(trans('minepilot::detection.filters.enabled')),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('enable')
                        ->label(trans('minepilot::detection.actions.enable_selected'))
                        ->icon('tabler-check')
                        ->action(fn (Collection $records) => self::setEnabled($records, true))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('disable')
                        ->label(trans('minepilot::detection.actions.disable_selected'))
                        ->icon('tabler-x')
                        ->action(fn (Collection $records) => self::setEnabled($records, false))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateHeading(trans('minepilot::detection.empty.heading'))
            ->emptyStateDescription(trans('minepilot::detection.empty.description'));
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListEggMappings::route('/'),
            'edit' => EditEggMapping::route('/{record}/edit'),
        ];
    }

    /** @param Collection<int, EggMapping> $records */
    private static function setEnabled(Collection $records, bool $enabled): void
    {
        // Enabling an Unknown mapping would show the AI on non-Minecraft servers (plan section 9, rule 13).
        $eligible = $enabled ? $records->filter(fn (EggMapping $m): bool => $m->software->isSupported()) : $records;
        $eligible->each(function (EggMapping $m) use ($enabled): void {
            // An admin's choice must not be replaced by later automatic detection.
            $m->update(['enabled' => $enabled, 'detected_automatically' => false]);
        });

        Notification::make()->success()
            ->title(trans($enabled ? 'minepilot::detection.notifications.enabled' : 'minepilot::detection.notifications.disabled', ['count' => $eligible->count()]))
            ->send();

        if ($records->count() > $eligible->count()) {
            Notification::make()->warning()
                ->title(trans('minepilot::detection.notifications.skipped_unknown', ['count' => $records->count() - $eligible->count()]))
                ->send();
        }
    }

    /** @return array<string, string> */
    private static function softwareOptions(): array
    {
        return collect(ServerSoftware::cases())->mapWithKeys(fn (ServerSoftware $s): array => [$s->value => $s->label()])->all();
    }

    /** @return array<string, string> */
    private static function editionOptions(): array
    {
        return collect(Edition::cases())->mapWithKeys(fn (Edition $e): array => [$e->value => $e->label()])->all();
    }
}
