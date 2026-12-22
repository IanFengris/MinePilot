<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Top-bar status pill (server panel only). Placeholder that prints "MinePilot";
 * MC-25 adds polling of the run status. Never reads or changes conversation state.
 */
final class StatusPill extends Component
{
    public function render(): View
    {
        return view('minepilot::livewire.status-pill');
    }
}
