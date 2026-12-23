<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace Database\Factories;

use App\Models\Egg;
use Illuminate\Database\Eloquent\Factories\Factory;
use MinePilot\Enums\Edition;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Models\EggMapping;

/** @extends Factory<EggMapping> */
final class EggMappingFactory extends Factory
{
    protected $model = EggMapping::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'egg_id' => Egg::factory(),
            'software' => ServerSoftware::Paper,
            'edition' => Edition::Java,
            'enabled' => true,
            'detected_automatically' => true,
            'notes' => null,
        ];
    }
}
