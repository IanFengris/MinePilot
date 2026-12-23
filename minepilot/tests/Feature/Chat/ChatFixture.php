<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Chat;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use MinePilot\Agents\StoreActivitySink;
use MinePilot\Agents\ProviderSource;
use MinePilot\Agents\RunActors;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Chat\ChatService;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\ProviderType;
use MinePilot\Jobs\AgentResumer;
use MinePilot\Jobs\Contracts\ResumesAgent;
use MinePilot\Models\AiConnection;
use MinePilot\Support\CacheKeys;
use MinePilot\Tests\Fakes\FakeProviderAdapter;
use MinePilot\Tests\Feature\Plans\PlansFixture;
use MinePilot\Plans\Contracts\PlanReviewer;
use MinePilot\Plans\Plan;
use MinePilot\Tools\Contracts\ActivitySink;

/**
 * A Minecraft server, a user who may do everything, a scripted AI and the real chat runtime. Queued jobs run
 * inline (sync queue), so one ChatService call plays a whole turn. No Livewire component exists anywhere,
 * which is exactly the "user left the page" situation of requirement R20.
 */
final class ChatFixture
{
    public readonly User $user;

    public readonly Server $server;

    private function __construct(public readonly PlansFixture $base, public readonly FakeProviderAdapter $adapter)
    {
        $this->user = $base->user;
        $this->server = $base->server;
    }

    public static function make(): self
    {
        $base = PlansFixture::make();
        config(['queue.default' => 'sync', 'minepilot.chat_notifications' => false]);

        $self = new self($base, new FakeProviderAdapter());
        $self->useAdapter($self->adapter);
        app()->instance(RunActors::class, new FakeRunActors($self->user, $self->server));
        app()->bind(ResumesAgent::class, AgentResumer::class);
        app()->bind(ActivitySink::class, StoreActivitySink::class);
        // The reviewer is another ticket and would call the scripted AI; here every plan is simply fine.
        app()->bind(PlanReviewer::class, static fn (): PlanReviewer => new class () implements PlanReviewer {
            public function review(Plan $plan, User $user): array
            {
                return ['verdict' => PlanReviewer::VERDICT_OK, 'notes' => []];
            }
        });

        // The model list comes from the cache, so no provider is asked for it.
        Cache::put(CacheKeys::models($self->user->id, ProviderType::OpenAi->value), [[
            'id' => 'test-model', 'label' => 'Test', 'tier' => 'standard', 'context' => 100000, 'images' => false, 'tools' => true,
        ]], 3600);

        return $self;
    }

    public function useAdapter(ProviderAdapter $adapter): void
    {
        $connection = new AiConnection(['user_id' => $this->user->id, 'provider' => ProviderType::OpenAi]);
        app()->instance(ProviderSource::class, new FakeProviderSource($adapter, $connection));
    }

    /** Resolved fresh on every call, so a Bus::fake() made by the test is respected. */
    public function chat(): ChatService
    {
        return app(ChatService::class);
    }

    public function store(): ConversationStore
    {
        return app(ConversationStore::class);
    }

    public function state(): ConversationState
    {
        return $this->store()->get($this->user->id, $this->server->id) ?? throw new \LogicException('No conversation.');
    }

    /** @return list<string> */
    public function toolNames(int $request = 0): array
    {
        return array_map(static fn ($tool): string => $tool->name, $this->adapter->requests[$request]->tools);
    }
}
