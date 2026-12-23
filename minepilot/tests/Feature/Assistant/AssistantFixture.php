<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Assistant;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\RunStatus;
use MinePilot\Filament\Server\Support\AssistantContext;
use MinePilot\Livewire\AssistantChat;
use MinePilot\Tests\Feature\Chat\ChatFixture;

/** The chat fixture (real services, scripted AI) plus the page component seen by the fixture user. */
final class AssistantFixture
{
    public static function make(string $wings = '1.0.0'): ChatFixture
    {
        // The Wings version banner asks the node; no test talks to a real one.
        Http::fake(['*' => Http::response([
            'architecture' => 'x', 'cpu_count' => 1, 'kernel_version' => 'x', 'os' => 'x', 'version' => $wings,
        ], 200, ['User-Agent' => 'Pelican Wings'])]); // Pelican rejects answers without a Wings user agent.
        $f = ChatFixture::make();
        app()->instance(AssistantContext::class, new class ($f->user, $f->server) extends AssistantContext {
            public function __construct(private readonly User $viewer, private readonly Server $viewed)
            {
            }

            public function user(): User
            {
                return $this->viewer;
            }

            public function server(int $serverId, bool $viewOnly = false): Server
            {
                return $this->viewed;
            }
        });
        $f->chat()->conversation($f->user, $f->server);

        return $f;
    }

    public static function page(ChatFixture $f): Testable
    {
        return Livewire::test(AssistantChat::class, ['serverId' => $f->server->id]);
    }

    /** @param array<string, mixed> $payload */
    public static function pending(ChatFixture $f, PendingType $type, array $payload): ConversationState
    {
        return $f->store()->update($f->user->id, $f->server->id, static function (ConversationState $s) use ($type, $payload): void {
            $s->runStatus = RunStatus::WaitingForUser;
            $s->pending = new PendingInteraction('pending-1', $type, $payload, now()->toImmutable(), 'call_1');
        });
    }
}
