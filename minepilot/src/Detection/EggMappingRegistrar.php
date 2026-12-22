<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Models\EggMapping;

/** Database-backed EggMappingStore. Never overwrites an admin's mapping. */
final class EggMappingRegistrar implements EggMappingStore
{
    public function find(int $eggId): ?EggMapping
    {
        return EggMapping::query()->where('egg_id', $eggId)->first();
    }

    public function createIfMissing(int $eggId, ServerSoftware $software): EggMapping
    {
        return EggMapping::query()->firstOrCreate(
            ['egg_id' => $eggId],
            [
                'software' => $software,
                'edition' => $software->edition(),
                'enabled' => $software->isSupported(),
                'detected_automatically' => true,
            ],
        );
    }
}
