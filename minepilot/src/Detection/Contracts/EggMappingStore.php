<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection\Contracts;

use MinePilot\Enums\ServerSoftware;
use MinePilot\Models\EggMapping;

/** Storage of egg to software mappings; lets detector tests run without a database. */
interface EggMappingStore
{
    public function find(int $eggId): ?EggMapping;

    /**
     * Creates an automatic mapping if the egg has none. Enabled only when the software is a known
     * Minecraft software; Unknown is always disabled. An existing automatic mapping that is still
     * Unknown is upgraded when a known software is passed. Admin-edited mappings are never changed.
     */
    public function createIfMissing(int $eggId, ServerSoftware $software): EggMapping;
}
