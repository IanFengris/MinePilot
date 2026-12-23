<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai;

use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Enums\ModelTier;
use MinePilot\Enums\ProviderType;

/**
 * Reads the bundled model data in resources/models/<provider>.php and fills in tier, context
 * window and capabilities for model ids. Offline only: never calls a provider.
 */
final class StaticModelCatalog
{
    /** Context window assumed for a model that is not in the bundled data. */
    public const DEFAULT_CONTEXT_WINDOW = 32000;

    /** @var array<string, list<ModelInfo>> models already loaded, by provider value */
    private array $loaded = [];

    /** @return list<ModelInfo> */
    public function forProvider(ProviderType $provider): array
    {
        return $this->loaded[$provider->value] ??= $this->load($provider);
    }

    /**
     * Describes a model id: bundled data when the id (or a dated variant of it) is known,
     * otherwise the defaults (tier standard, 32k context, no images, tools allowed).
     */
    public function resolve(ProviderType $provider, string $id, ?string $label = null): ModelInfo
    {
        $known = $this->find($provider, $id);
        $label = $label !== null && $label !== '' ? $label : ($known?->label ?? $id);

        return new ModelInfo(
            $id,
            $label,
            $known?->tier ?? ModelTier::Standard,
            $known?->contextWindow ?? self::DEFAULT_CONTEXT_WINDOW,
            $known?->supportsImages ?? false,
            $known?->supportsTools ?? true,
        );
    }

    /** Exact match first, then the longest bundled id that is a prefix ("gpt-x-2026-01-01" → "gpt-x"). */
    public function find(ProviderType $provider, string $id): ?ModelInfo
    {
        $best = null;
        foreach ($this->forProvider($provider) as $model) {
            if ($model->id === $id) {
                return $model;
            }
            if (str_starts_with($id, $model->id) && ($best === null || strlen($model->id) > strlen($best->id))) {
                $best = $model;
            }
        }

        return $best;
    }

    /** @return list<ModelInfo> */
    private function load(ProviderType $provider): array
    {
        $file = dirname(__DIR__, 2).'/resources/models/'.$provider->value.'.php';
        if (! is_file($file)) {
            return [];
        }

        $models = [];
        foreach ((array) require $file as $row) {
            $models[] = new ModelInfo(
                (string) $row['id'],
                (string) $row['label'],
                ModelTier::from((string) $row['tier']),
                (int) $row['context'],
                (bool) $row['images'],
                (bool) $row['tools'],
            );
        }

        return $models;
    }
}
