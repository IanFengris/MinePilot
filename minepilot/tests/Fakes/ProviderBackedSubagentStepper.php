<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use Closure;
use Illuminate\Support\Str;
use MinePilot\Agents\Contracts\SubagentStepper;
use MinePilot\Agents\StepOutcome;
use MinePilot\Agents\ToolGate;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Tools\ToolContext;
use Carbon\CarbonImmutable;

/**
 * A miniature orchestrator for tests: one FakeProviderAdapter round trip per step on the subagent's own
 * message list, tool calls go through the real ToolGate. Text without tool calls ends the subagent.
 */
final class ProviderBackedSubagentStepper implements SubagentStepper
{
    /** @param Closure(ConversationState, string): ToolContext $contextFor */
    public function __construct(
        private readonly ConversationStore $store,
        private readonly FakeProviderAdapter $provider,
        private readonly ToolGate $gate,
        private readonly Closure $contextFor,
    ) {
    }

    public function step(int $userId, int $serverId, string $conversationId, string $runId, string $agentId): StepOutcome
    {
        $state = $this->store->get($userId, $serverId);
        $messages = array_map(static fn (StoredMessage $m) => $m->toMessage(), $state->subagents[$agentId]);
        $response = $this->provider->chat(new ChatRequest('fake', 'system', $messages, [], 1000, false));

        $results = [];
        foreach ($response->toolCalls as $call) {
            $result = $this->gate->run(($this->contextFor)($state, $agentId), $call->name, $call->arguments);
            $results[] = new StoredMessage((string) Str::uuid(), MessageRole::Tool, $result->forAi, CarbonImmutable::now(), toolCallId: $call->id, agentId: $agentId);
        }

        $this->store->update($userId, $serverId, function (ConversationState $s) use ($agentId, $response, $results): void {
            $s->subagents[$agentId][] = new StoredMessage((string) Str::uuid(), MessageRole::Assistant, $response->text, CarbonImmutable::now(), $response->toolCalls, agentId: $agentId);
            array_push($s->subagents[$agentId], ...$results);
        });

        return $response->hasToolCalls() ? StepOutcome::Continue : StepOutcome::Done;
    }
}
