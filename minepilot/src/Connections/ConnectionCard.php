<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections;

use MinePilot\Connections\OAuth\OAuthCredentials;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;

/**
 * Display-only snapshot of one provider card. Holds a masked hint at most, never a credential,
 * so it is safe to render and to keep in Livewire responses.
 */
final readonly class ConnectionCard
{
    private const MASK = '••••';

    private const KEY_LAST_CHARS = 4;

    public function __construct(
        public ProviderType $provider,
        public ConnectionStatus $status,
        public ?string $hint = null,
        public bool $isDefault = false,
        public ?string $defaultModel = null,
        public ?string $baseUrl = null,
        public bool $needsReauth = false,
    ) {
    }

    public static function fromConnection(ProviderType $provider, ?AiConnection $connection): self
    {
        if ($connection === null) {
            return new self($provider, ConnectionStatus::NotConnected);
        }

        // The flag is written by TokenRefresher / ChatGptPlanAdapter (same constant); only OAuth rows carry it.
        $needsReauth = $connection->auth_type === AuthType::OAuth && OAuthCredentials::flagged((array) $connection->credentials);
        $status = $needsReauth ? ConnectionStatus::Error : ConnectionStatus::Connected;

        return new self(
            $provider,
            $status,
            self::hint($connection),
            (bool) $connection->is_default,
            $connection->default_model,
            $connection->base_url,
            $needsReauth,
        );
    }

    private static function hint(AiConnection $connection): ?string
    {
        $credentials = $connection->credentials;

        if ($connection->auth_type === AuthType::OAuth) {
            return isset($credentials['email']) ? (string) $credentials['email'] : null;
        }

        $key = (string) ($credentials['api_key'] ?? '');

        // A short key (possible on self-hosted servers) would be shown almost whole.
        $tail = strlen($key) > 3 * self::KEY_LAST_CHARS ? substr($key, -self::KEY_LAST_CHARS) : '';

        return $key === '' ? null : self::MASK.$tail;
    }
}
