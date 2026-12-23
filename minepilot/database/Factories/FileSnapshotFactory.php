<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use MinePilot\Models\ChangeRecord;
use MinePilot\Models\FileSnapshot;

/** @extends Factory<FileSnapshot> */
final class FileSnapshotFactory extends Factory
{
    protected $model = FileSnapshot::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'change_record_id' => ChangeRecord::factory(),
            'server_id' => fn (array $attributes) => ChangeRecord::query()
                ->findOrFail($attributes['change_record_id'])->server_id,
            'path' => '/server.properties',
            'disk_path' => 'minepilot/snapshots/test/'.fake()->uuid().'.bin',
            'sha256' => hash('sha256', 'before'),
            'size_bytes' => 6,
            'existed' => true,
        ];
    }
}
