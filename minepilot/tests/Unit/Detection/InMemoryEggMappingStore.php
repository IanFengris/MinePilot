<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Detection;

use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Models\EggMapping;

/** Test double: keeps mappings in an array instead of the database. */
final class InMemoryEggMappingStore implements EggMappingStore
{
    /** @var array<int, EggMapping> */
    public array $mappings = [];

    public function find(int $eggId): ?EggMapping
    {
        return $this->mappings[$eggId] ?? null;
    }

    public function createIfMissing(int $eggId, ServerSoftware $software): EggMapping
    {
        return $this->mappings[$eggId] ??= DetectionFixtures::mapping($eggId, $software, $software->isSupported(), true);
    }
}
