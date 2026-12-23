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
use MinePilot\Connections\Contracts\OAuthConnector;
use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Connections\OAuth\ChatGptPlanConnector;
use MinePilot\Support\Net\ResolvingUrlValidator;
use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Detection\EggMappingRegistrar;
use MinePilot\Enums\AiPermission;
use MinePilot\Jobs\Contracts\ResumesAgent;
use MinePilot\Jobs\AgentResumer;
use MinePilot\Agents\ReviewerAgent;
use MinePilot\Agents\StoreActivitySink;
use MinePilot\Agents\OrchestratorSubagentStepper;
use MinePilot\Agents\Contracts\SubagentStepper;
use MinePilot\Agents\Review\Contracts\ReviewerAi;
use MinePilot\Agents\Review\ProviderReviewerAi;
use MinePilot\Conversation\Compaction\ConnectionSummaryModel;
use MinePilot\Conversation\Compaction\SummaryModel;
use MinePilot\Listeners\PurgeConversationsOnLogout;
use MinePilot\Plans\Contracts\PlanReviewer;
use MinePilot\Tools\Contracts\ActivitySink;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use MinePilot\Jobs\PruneAttachmentsJob;
use MinePilot\Jobs\PruneBackupsJob;
use MinePilot\Livewire\AssistantChat;
use MinePilot\Livewire\StatusPill;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\PelicanServerGateway;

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

        $this->app->bind(ServerGateway::class, PelicanServerGateway::class);
        $this->app->bind(OAuthConnector::class, ChatGptPlanConnector::class);
        $this->app->bind(UrlValidator::class, ResolvingUrlValidator::class);
        $this->app->bind(EggMappingStore::class, EggMappingRegistrar::class);
        $this->app->bind(ResumesAgent::class, AgentResumer::class);
        $this->app->bind(ActivitySink::class, StoreActivitySink::class);
        $this->app->bind(PlanReviewer::class, ReviewerAgent::class);
        $this->app->bind(ReviewerAi::class, ProviderReviewerAi::class);
        $this->app->bind(SummaryModel::class, ConnectionSummaryModel::class);
        $this->app->bind(SubagentStepper::class, OrchestratorSubagentStepper::class);

        // Signature (Panel 1.0.0): registerCustomPermissions(string $name, array $permissions,
        // ?string $translationPrefix, null|string|BackedEnum $icon, ?bool $hidden).
        // Labels come from "<prefix>.minepilot_title|_desc|_<permission>" (lang/en/permissions.php).
        Subuser::registerCustomPermissions(
            self::PERMISSION_GROUP,
            AiPermission::values(),
            'minepilot::permissions',
            'tabler-robot',
            false,
        );
    }

    public function boot(): void
    {
        Livewire::component('minepilot-status-pill', StatusPill::class);
        Livewire::component('minepilot-assistant-chat', AssistantChat::class);
        Event::listen(Logout::class, PurgeConversationsOnLogout::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new PruneBackupsJob(), config('minepilot.queue'))->daily();
            $schedule->job(new PruneAttachmentsJob(), config('minepilot.queue'))->hourly();
        });
    }
}
