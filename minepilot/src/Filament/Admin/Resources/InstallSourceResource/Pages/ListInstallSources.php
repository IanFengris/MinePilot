<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Admin\Resources\InstallSourceResource\Pages;

use Filament\Resources\Pages\ListRecords;
use MinePilot\Filament\Admin\Resources\InstallSourceResource;

/** Table of all download sources. */
class ListInstallSources extends ListRecords
{
    protected static string $resource = InstallSourceResource::class;
}
