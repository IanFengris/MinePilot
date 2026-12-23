<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Admin\Resources\EggMappingResource\Pages;

use Filament\Resources\Pages\EditRecord;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Filament\Admin\Resources\EggMappingResource;

/** Edit form for one egg mapping. */
class EditEggMapping extends EditRecord
{
    protected static string $resource = EggMappingResource::class;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // An admin's choice must not be replaced by later automatic detection.
        $data['detected_automatically'] = false;
        // SECURITY: Unknown software is never enabled (plan section 9, rule 13).
        if (($data['software'] ?? null) === ServerSoftware::Unknown->value) {
            $data['enabled'] = false;
        }

        return $data;
    }
}
