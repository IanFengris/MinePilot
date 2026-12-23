<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Admin\Resources\InstallSourceResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use MinePilot\Filament\Admin\Resources\InstallSourceResource;
use MinePilot\Models\InstallSource;
use MinePilot\Sources\SourceKey;

/** Edit form for one download source. */
class EditInstallSource extends EditRecord
{
    protected static string $resource = InstallSourceResource::class;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var InstallSource $source */
        $source = $this->record;
        $needsKey = SourceKey::tryFrom($source->key)?->needsApiKey() === true;

        // A source that needs an API key cannot be enabled without one (the registry would skip it anyway).
        if ($needsKey && ($data['enabled'] ?? false) && blank($data['api_key'] ?? null) && blank($source->api_key)) {
            $data['enabled'] = false;
            Notification::make()->warning()->title(trans('minepilot::sources.notifications.key_required'))->send();
        }

        return $data;
    }
}
