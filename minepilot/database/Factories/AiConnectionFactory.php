<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;

/** @extends Factory<AiConnection> */
final class AiConnectionFactory extends Factory
{
    protected $model = AiConnection::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => ProviderType::OpenAi,
            'auth_type' => AuthType::ApiKey,
            'credentials' => ['api_key' => 'sk-test-'.fake()->regexify('[A-Za-z0-9]{24}')],
            'base_url' => null,
            'default_model' => null,
            'is_default' => false,
            'last_tested_at' => null,
        ];
    }
}
