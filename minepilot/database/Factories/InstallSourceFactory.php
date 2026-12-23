<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use MinePilot\Models\InstallSource;

/** @extends Factory<InstallSource> */
final class InstallSourceFactory extends Factory
{
    protected $model = InstallSource::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => 'modrinth',
            'enabled' => true,
            'api_key' => null,
        ];
    }
}
