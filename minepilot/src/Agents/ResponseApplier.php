<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Str;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\StopReason;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\MessageRole;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;

/**
 * Applies one AI answer (flow 8.2 steps 7 and 9): stores the assistant message with its usage, then either
 * runs the tool calls or ends the turn. If the user pressed Stop while the provider was answering, the answer
 * is dropped (its tool calls never run), but its token usage is still counted.
 */
final class ResponseApplier
{
    public function __construct(
        private readonly RunGuard $guard,
        private readonly Transcript $transcript,
        private readonly SecretRedactor $redactor,
        private readonly RunFinisher $finisher,
        private readonly ToolRunner $tools,
        private readonly RunNotifier $notifier,
        private readonly Clock $clock,
    ) {
    }

    /** @throws StaleAgentRun */
    public function apply(RunRef $ref, User $user, Server $server, AgentRole $role, ChatResponse $response): StepOutcome
    {
        $calls = [];
        $stopped = false;
        $this->guard->mutate($ref, function (ConversationState $state) use ($ref, $response, &$calls, &$stopped): void {
            $state->addUsage($ref->agentId, $response->usage);
            if ($state->cancelRequested) {
                $stopped = true;

                return;
            }
            $text = $this->redactor->redactText($response->text);
            if ($response->stopReason === StopReason::MAX_TOKENS && ! $response->hasToolCalls()) {
                $text = trim($text."\n\n".__('minepilot::chat.errors.answer_cut'));
            }
            if (trim($text) === '' && ! $response->hasToolCalls()) {
                $text = __('minepilot::chat.errors.no_answer');
            }
            $calls = $this->withUniqueIds($state, $ref, $response->toolCalls);
            $message = new StoredMessage(
                (string) Str::uuid(),
                MessageRole::Assistant,
                $text,
                $this->clock->now(),
                $calls,
                null,
                $ref->agentId,
                $response->usage,
                [],
                $response->citations,
                $response->hasToolCalls() ? $this->withCallIds($response->reasoning, $response->toolCalls, $calls) : [], // only needed to continue after a tool call
            );
            $this->transcript->append($state, $message);
        });

        if ($stopped) {
            $this->finisher->stopped($ref);

            return StepOutcome::Stopped;
        }

        if (! $response->hasToolCalls()) {
            return $this->finish($ref, $user);
        }

        // SECURITY: the arguments of a cut answer may be incomplete (half a file), so none of its calls run.
        return $response->stopReason === StopReason::MAX_TOKENS
            ? $this->tools->skipAll($ref, $calls, __('minepilot::chat.tools.skipped_cut'))
            : $this->tools->runAll($ref, $user, $server, $role, $calls);
    }

    /**
     * Ollama and some OpenRouter models number their calls from 0 in every answer. A result is matched to its call
     * by id within the whole history, so a repeated id would make the new result look already delivered.
     *
     * @param  list<ToolCall>  $calls
     * @return list<ToolCall>
     */
    private function withUniqueIds(ConversationState $state, RunRef $ref, array $calls): array
    {
        $used = [];
        foreach ($this->transcript->of($state, $ref->agentId) as $message) {
            foreach ($message->toolCalls as $call) {
                $used[$call->id] = true;
            }
        }

        $unique = [];
        foreach ($calls as $call) {
            if ($call->id === '' || isset($used[$call->id])) {
                $call = new ToolCall(Str::random(12).$call->id, $call->name, $call->arguments); // a prefix keeps Gemini's "|signature"
            }
            $used[$call->id] = true;
            $unique[] = $call;
        }

        return $unique;
    }

    /**
     * Signed reasoning names the call it belongs to, so a renamed call is renamed there too.
     *
     * @param  list<array<string, mixed>>  $reasoning
     * @param  list<ToolCall>  $before
     * @param  list<ToolCall>  $after  the same calls with their new ids
     * @return list<array<string, mixed>>
     */
    private function withCallIds(array $reasoning, array $before, array $after): array
    {
        $ids = array_map(static fn (ToolCall $call): string => $call->id, $before);

        return array_map(static function (array $entry) use ($ids, $after): array {
            $index = array_search($entry['id'] ?? null, $ids, true);

            return $index === false ? $entry : ['id' => $after[$index]->id] + $entry;
        }, $reasoning);
    }

    private function finish(RunRef $ref, User $user): StepOutcome
    {
        $state = $this->finisher->idle($ref);
        if ($ref->isMain()) {
            $this->notifier->finished($user, $state);
        }

        return StepOutcome::Done;
    }
}
