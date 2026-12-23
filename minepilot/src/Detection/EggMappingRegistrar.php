<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use Illuminate\Database\UniqueConstraintViolationException;
use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Models\EggMapping;

/** Database-backed EggMappingStore. Never overwrites an admin's mapping. */
final class EggMappingRegistrar implements EggMappingStore
{
    public function find(int $eggId): ?EggMapping
    {
        return EggMapping::query()->where('egg_id', $eggId)->first();
    }

    public function createIfMissing(int $eggId, ServerSoftware $software): EggMapping
    {
        $mapping = $this->find($eggId);

        if ($mapping === null) {
            return $this->create($eggId, $software);
        }

        // An automatic "Unknown" row is upgraded once the software is recognised; admin rows never change.
        if ($mapping->detected_automatically && $mapping->software === ServerSoftware::Unknown && $software !== ServerSoftware::Unknown) {
            $mapping->update([
                'software' => $software,
                'edition' => $software->edition(),
                'enabled' => $software->isSupported(),
            ]);
        }

        return $mapping;
    }

    private function create(int $eggId, ServerSoftware $software): EggMapping
    {
        try {
            return EggMapping::query()->create([
                'egg_id' => $eggId,
                'software' => $software,
                'edition' => $software->edition(),
                'enabled' => $software->isSupported(),
                'detected_automatically' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two servers of a new egg were detected at the same time; the other one won.
            return $this->find($eggId) ?? throw new \LogicException('Egg mapping vanished after a unique violation.');
        }
    }
}
