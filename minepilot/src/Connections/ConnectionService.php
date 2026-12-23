<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Ai\ProviderFactory;
use MinePilot\Connections\Contracts\OAuthConnector;
use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;

/**
 * Application service behind the AI Connections page: connect, test, disconnect and default handling.
 * Never returns or logs credentials, and never touches a connection that belongs to another user.
 */
final class ConnectionService
{
    public function __construct(
        private readonly ProviderFactory $providers,
        private readonly UrlValidator $urlValidator,
        private readonly OAuthConnector $oauth,
        private readonly ModelCatalog $catalog,
    ) {
    }

    /** Creates or replaces the user's API-key connection for a provider (Ollama: base URL, key optional). */
    public function connectWithApiKey(User $user, ProviderType $provider, string $apiKey, ?string $baseUrl = null): AiConnection
    {
        if ($provider->defaultAuthType() !== AuthType::ApiKey) {
            throw new InvalidConnectionInput(InvalidConnectionInput::REASON_UNSUPPORTED_PROVIDER);
        }

        $apiKey = trim($apiKey);
        if ($apiKey === '' && ! $provider->requiresBaseUrl()) {
            throw new InvalidConnectionInput(InvalidConnectionInput::REASON_MISSING_KEY);
        }
        $baseUrl = $this->validatedBaseUrl($provider, $baseUrl);

        $connection = $this->connectionFor($user, $provider) ?? new AiConnection(['user_id' => $user->id, 'provider' => $provider]);
        $this->assertOwns($user, $connection);

        $connection->fill([
            'auth_type' => AuthType::ApiKey,
            'credentials' => $apiKey === '' ? [] : ['api_key' => $apiKey],
            'base_url' => $baseUrl,
        ]);
        $connection->is_default = (bool) $connection->is_default || $this->defaultFor($user) === null;
        $connection->save();
        $this->catalog->forget($connection); // a new key or URL may offer other models

        return $connection;
    }

    /** Calls the provider and records the time of a successful test. */
    public function test(User $user, ProviderType $provider): ConnectionTestResult
    {
        $connection = $this->requireConnection($user, $provider);

        try {
            $result = $this->providers->for($connection)->testConnection();
        } catch (ProviderError $e) {
            return new ConnectionTestResult(false, $e->userMessage());
        }

        if ($result->ok) {
            $connection->forceFill(['last_tested_at' => now()])->save();
        }

        return $result;
    }

    /** Deletes the connection; another connection becomes the default if this one was. */
    public function disconnect(User $user, ProviderType $provider): void
    {
        $connection = $this->requireConnection($user, $provider);
        $wasDefault = (bool) $connection->is_default;

        if ($connection->auth_type === AuthType::OAuth) {
            $this->oauth->disconnect($connection);
        }
        AiConnection::query()->whereKey($connection->getKey())->delete();
        $this->catalog->forget($connection);

        if ($wasDefault) {
            AiConnection::query()->where('user_id', $user->id)->orderBy('id')->first()?->forceFill(['is_default' => true])->save();
        }
    }

    /** Makes this connection the user's only default, optionally choosing its default model. */
    public function setDefault(User $user, ProviderType $provider, ?string $model = null): AiConnection
    {
        $connection = $this->requireConnection($user, $provider);
        if ($model !== null && ! $this->catalog->offers($connection, $model)) {
            throw new InvalidConnectionInput(InvalidConnectionInput::REASON_UNKNOWN_MODEL);
        }

        DB::transaction(function () use ($user, $connection, $model): void {
            AiConnection::query()->where('user_id', $user->id)->update(['is_default' => false]);
            $connection->is_default = true;
            if ($model !== null) {
                $connection->default_model = $model;
            }
            $connection->save();
        });
        $this->catalog->forget($connection);

        return $connection;
    }

    public function defaultFor(User $user): ?AiConnection
    {
        return AiConnection::query()->where('user_id', $user->id)->where('is_default', true)->first();
    }

    public function connectionFor(User $user, ProviderType $provider): ?AiConnection
    {
        return AiConnection::query()->where('user_id', $user->id)->where('provider', $provider->value)->first();
    }

    /** @throws AccessDenied when the connection belongs to someone else */
    public function findById(User $user, int $connectionId): AiConnection
    {
        $connection = AiConnection::query()->findOrFail($connectionId);
        $this->assertOwns($user, $connection);

        return $connection;
    }

    /**
     * One card per provider the user may see. The ChatGPT card is hidden when the admin turned it off,
     * unless a sign-in is still stored: the user must be able to delete it.
     *
     * @return list<ConnectionCard>
     */
    public function cards(User $user): array
    {
        $connections = AiConnection::query()->where('user_id', $user->id)->get()->keyBy(fn (AiConnection $c): string => $c->provider->value);
        $cards = [];

        foreach (ProviderType::cases() as $provider) {
            if ($provider === ProviderType::ChatGptPlan && ! config('minepilot.chatgpt_plan_login') && ! $connections->has($provider->value)) {
                continue;
            }
            $cards[] = ConnectionCard::fromConnection($provider, $connections->get($provider->value));
        }

        return $cards;
    }

    /** SECURITY: every connection access goes through this check (plan rule 12). */
    public function assertOwns(User $user, AiConnection $connection): void
    {
        if ($connection->exists && (int) $connection->user_id !== (int) $user->id) {
            throw new AccessDenied();
        }
    }

    private function requireConnection(User $user, ProviderType $provider): AiConnection
    {
        $connection = $this->connectionFor($user, $provider)
            ?? throw new InvalidConnectionInput(InvalidConnectionInput::REASON_NOT_CONNECTED);
        $this->assertOwns($user, $connection);

        return $connection;
    }

    private function validatedBaseUrl(ProviderType $provider, ?string $baseUrl): ?string
    {
        if (! $provider->requiresBaseUrl()) {
            return null;
        }

        $baseUrl = rtrim(trim((string) $baseUrl), '/');
        if ($baseUrl === '') {
            throw new InvalidConnectionInput(InvalidConnectionInput::REASON_MISSING_BASE_URL);
        }
        $this->urlValidator->assertSafe($baseUrl, (bool) config('minepilot.allow_private_ollama'));

        return $baseUrl;
    }
}
