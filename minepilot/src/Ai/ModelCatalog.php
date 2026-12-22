<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai;

use Illuminate\Support\Facades\Cache;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Enums\ModelTier;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;
use MinePilot\Support\CacheKeys;

/**
 * The models a connection can use: the provider's live list (adapters already add tier, context and
 * capabilities from the bundled data), cached for one hour per user and provider.
 * A failing provider never breaks the page: the bundled list is used and not cached.
 */
final class ModelCatalog
{
    public const CACHE_TTL_SECONDS = 3600;

    public function __construct(private readonly ProviderFactory $providers, private readonly StaticModelCatalog $static)
    {
    }

    /** @return list<ModelInfo> */
    public function forProvider(AiConnection $connection): array
    {
        $cached = Cache::get($this->key($connection));
        if (is_array($cached)) {
            return array_map($this->fromArray(...), $cached);
        }

        try {
            $models = $this->providers->for($connection)->listModels();
        } catch (ProviderError) {
            return $this->static->forProvider($connection->provider);
        }

        Cache::put($this->key($connection), array_map($this->toArray(...), $models), self::CACHE_TTL_SECONDS);

        return $models;
    }

    /** Drops the cached list, e.g. after the user reconnects with another key or account. */
    public function forget(AiConnection $connection): void
    {
        Cache::forget($this->key($connection));
    }

    private function key(AiConnection $connection): string
    {
        return CacheKeys::models($connection->user_id, $connection->provider->value);
    }

    /** @return array<string, mixed> */
    private function toArray(ModelInfo $model): array
    {
        return [
            'id' => $model->id, 'label' => $model->label, 'tier' => $model->tier->value,
            'context' => $model->contextWindow, 'images' => $model->supportsImages, 'tools' => $model->supportsTools,
        ];
    }

    /** @param array<string, mixed> $data */
    private function fromArray(array $data): ModelInfo
    {
        return new ModelInfo(
            (string) $data['id'], (string) $data['label'], ModelTier::from((string) $data['tier']),
            (int) $data['context'], (bool) $data['images'], (bool) $data['tools'],
        );
    }
}
