<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace Database\Factories;

use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\StepType;
use MinePilot\Models\ChangeRecord;

/** @extends Factory<ChangeRecord> */
final class ChangeRecordFactory extends Factory
{
    protected $model = ChangeRecord::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'server_id' => Server::factory(),
            'user_id' => User::factory(),
            'execution_id' => (string) \Illuminate\Support\Str::uuid(),
            'plan_hash' => hash('sha256', (string) Str::uuid()),
            'step_index' => 0,
            'step_type' => StepType::FileWrite,
            'target_path' => '/server.properties',
            'summary' => 'Edit server.properties',
            'status' => ChangeStatus::Applied,
            'backup_uuid' => null,
            'after_sha256' => hash('sha256', 'after'),
            'error' => null,
            'execution_id' => (string) Str::uuid(),
            'conversation_id' => (string) Str::uuid(),
        ];
    }
}
