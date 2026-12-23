<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace Database\Factories;

use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;
use MinePilot\Models\ServerSettings;

/** @extends Factory<ServerSettings> */
final class ServerSettingsFactory extends Factory
{
    protected $model = ServerSettings::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'snapshot_retention_days' => 30,
            'snapshot_max_mb' => 200,
            'full_backup_before_major' => true,
            'auto_rollback' => false,
        ];
    }
}
