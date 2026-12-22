<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Providers;

use App\Models\Subuser;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use MinePilot\Livewire\StatusPill;

/**
 * Hooks MinePilot into Pelican: subuser permission group, Livewire aliases and
 * the scheduler. Pelican auto-registers every class in src/Providers.
 * Never contains business logic.
 */
final class MinePilotServiceProvider extends ServiceProvider
{
    /** Subuser permission group; stored as "minepilot.<permission>" in subusers.permissions. */
    private const PERMISSION_GROUP = 'minepilot';

    public function register(): void
    {
        // Pelican's PluginService already loads config/minepilot.php; this only
        // matters when the plugin is booted outside the plugin loader (tests).
        if (!config()->has('minepilot')) {
            $this->mergeConfigFrom(__DIR__ . '/../../config/minepilot.php', 'minepilot');
        }

        // Signature (Panel 1.0.0): registerCustomPermissions(string $name, array $permissions,
        // ?string $translationPrefix, null|string|BackedEnum $icon, ?bool $hidden).
        // Labels come from "<prefix>.minepilot_title|_desc|_<permission>" (lang/en/permissions.php).
        // PLACEHOLDER: only "use" until MC-05 switches this to AiPermission::values().
        Subuser::registerCustomPermissions(
            self::PERMISSION_GROUP,
            ['use'],
            'minepilot::permissions',
            'tabler-robot',
            false,
        );
    }

    public function boot(): void
    {
        Livewire::component('minepilot-status-pill', StatusPill::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // PLACEHOLDER (MC-09): $schedule->job(new PruneBackupsJob(), config('minepilot.queue'))->daily();
        });
    }
}
