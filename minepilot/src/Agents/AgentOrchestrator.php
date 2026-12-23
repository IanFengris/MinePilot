<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use MinePilot\Access\AccessGuard;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ToolDefinition;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\AgentRole;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Exceptions\NoAiConnection;
use MinePilot\Tools\ToolRegistry;
use MinePilot\Tools\Web\WebSearchTool;
use MinePilot\Web\WebSearchService;
use Throwable;

/**
 * Flow 8.2: exactly ONE AI round trip plus the read tools it asked for. The main agent uses the main message
 * list; a subagent only its own list and read tools (the role decides, ToolGate enforces). Every write checks
 * the run ids, so a late call changes nothing. A provider error is final: it is shown, never retried.
 * Never mutates the server.
 */
final class AgentOrchestrator
{
    public function __construct(
        private readonly RunGuard $guard,
        private readonly RunActors $actors,
        private readonly AccessGuard $access,
        private readonly ProviderSource $providers,
        private readonly ModelResolver $models,
        private readonly ContextPreparer $context,
        private readonly ToolRegistry $tools,
        private readonly AiCall $ai,
        private readonly ResponseApplier $responses,
        private readonly RunFinisher $finisher,
        private readonly RunNotifier $notifier,
        private readonly WebSearchService $search,
    ) {
    }

    public function step(int $userId, int $serverId, string $conversationId, string $runId, string $agentId, AgentRole $role): StepOutcome
    {
        $ref = new RunRef($userId, $serverId, $conversationId, $runId, $agentId);

        try {
            return $this->guarded($ref, $role);
        } catch (StaleAgentRun) {
            // SECURITY: the conversation was stopped, deleted or replaced; leave it exactly as it is.
            return StepOutcome::Stopped;
        }
    }

    private function guarded(RunRef $ref, AgentRole $role): StepOutcome
    {
        $state = $this->guard->current($ref);
        if ($state === null) {
            return StepOutcome::Stopped;
        }
        if ($state->cancelRequested) {
            $this->finisher->stopped($ref);

            return StepOutcome::Stopped;
        }

        $user = $this->actors->user($ref->userId);
        $server = $this->actors->server($ref->serverId);
        if ($user === null || $server === null) {
            return StepOutcome::Stopped;
        }

        try {
            return $this->run($ref, $state, $user, $server, $role);
        } catch (StaleAgentRun $stale) {
            throw $stale;
        } catch (MinePilotException $error) {
            return $this->fail($ref, $user, $error->userMessage());
        } catch (Throwable $error) {
            // Class and ids only: the message of an unexpected error may hold file content or a secret.
            Log::channel((string) config('minepilot.log_channel'))->error('minepilot agent step crashed', [
                'conversation_id' => $ref->conversationId, 'agent_id' => $ref->agentId, 'exception' => $error::class,
            ]);

            return $this->fail($ref, $user, __('minepilot::chat.errors.unexpected'));
        }
    }

    private function run(RunRef $ref, ConversationState $state, User $user, Server $server, AgentRole $role): StepOutcome
    {
        $this->access->assertCanUse($user, $server);

        if ($this->overCap($ref, $state)) {
            $this->finisher->stepLimit($ref);

            return $ref->isMain() ? StepOutcome::Done : StepOutcome::Failed;
        }

        $connection = $this->providers->connectionFor($user) ?? throw new NoAiConnection();
        $adapter = $this->providers->adapterFor($connection);
        if ($state->provider !== $connection->provider) { // switched while the run waited for the user
            $state = $this->guard->mutate($ref, static function (ConversationState $saved) use ($connection): void {
                $saved->provider = $connection->provider;
            });
        }
        $model = $this->models->resolve($state, $connection);
        $built = $this->context->prepare($ref, $state, $user, $server, $role, $model);
        $tools = $this->tools->definitionsFor($state->mode, $role);
        $native = $adapter->supportsNativeWebSearch() && ! $this->search->isConfigured();
        if ($native) { // never both: Anthropic refuses a request with two tools called "web_search"
            $tools = array_values(array_filter($tools, static fn (ToolDefinition $tool): bool => $tool->name !== WebSearchTool::NAME));
        }

        $request = new ChatRequest(
            $model->id,
            $built->systemPrompt,
            $built->messages,
            $tools,
            (int) config('minepilot.response_reserve_tokens'),
            $native,
        );

        return $this->responses->apply($ref, $user, $server, $role, $this->ai->call($ref, $adapter, $request));
    }

    /** The safety stop against endless loops. Subagents are capped by their own loop (MC-13). */
    private function overCap(RunRef $ref, ConversationState $state): bool
    {
        return $ref->isMain() && $state->stepCounter > (int) config('minepilot.max_steps_per_turn');
    }

    private function fail(RunRef $ref, User $user, string $text): StepOutcome
    {
        $this->finisher->failed($ref, $text);
        if ($ref->isMain()) {
            $this->notifier->failed($user);
        }

        return StepOutcome::Failed;
    }
}
