<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use MinePilot\Models\InstallSource;
use MinePilot\Sources\SourceKey;

/**
 * Creates one InstallSource row per content source: all enabled except CurseForge, which needs an
 * admin API key first. Existing rows are left alone so an admin's choices survive a re-run.
 */
class MinePilotSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SourceKey::cases() as $key) {
            InstallSource::query()->firstOrCreate(['key' => $key->value], ['enabled' => ! $key->needsApiKey()]);
        }
    }
}
