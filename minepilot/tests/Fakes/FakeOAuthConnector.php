<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use App\Models\User;
use MinePilot\Connections\Contracts\OAuthConnector;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;

/** In-memory OAuthConnector for tests. Never calls a network. */
final class FakeOAuthConnector implements OAuthConnector
{
    /** @var list<int> ids of connections passed to disconnect() */
    public array $disconnected = [];

    public function start(User $user): string
    {
        return 'https://auth.example.test/authorize?state=fake';
    }

    public function completeFromPastedUrl(User $user, string $pastedUrl): AiConnection
    {
        return $this->store($user, ['access_token' => 'at-fake', 'email' => 'me@example.test']);
    }

    public function importCredentials(User $user, array $credentials): AiConnection
    {
        return $this->store($user, $credentials);
    }

    public function disconnect(AiConnection $connection): void
    {
        $this->disconnected[] = $connection->id;
        $connection->delete();
    }

    /** @param array<string, mixed> $credentials */
    private function store(User $user, array $credentials): AiConnection
    {
        return AiConnection::query()->updateOrCreate(
            ['user_id' => $user->id, 'provider' => ProviderType::ChatGptPlan->value],
            ['auth_type' => AuthType::OAuth, 'credentials' => $credentials],
        );
    }
}
