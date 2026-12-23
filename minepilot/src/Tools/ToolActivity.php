<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\AgentRole;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;
use MinePilot\Tools\Contracts\ActivitySink;
use Throwable;

/**
 * Times one tool call and reports it as an ActivityEvent to the ActivitySink (if one is bound).
 * Input and output are redacted and cut to a short length first. Never changes the tool's result.
 */
final class ToolActivity
{
    /** Agent id of the main agent, the parent of every subagent. */
    private const MAIN_AGENT_ID = 'main';

    public function __construct(
        private readonly Clock $clock,
        private readonly SecretRedactor $redactor,
        private readonly ?ActivitySink $sink = null,
    ) {
    }

    /**
     * Runs $call, records one event and returns the call's result. A thrown error is recorded as failed
     * and then rethrown.
     *
     * @param  array<string, mixed>  $arguments
     * @param  Closure(): ToolResult  $call
     */
    public function track(ToolContext $context, string $tool, array $arguments, Closure $call): ToolResult
    {
        $startedAt = $this->clock->now();

        try {
            $result = $call();
        } catch (Throwable $error) {
            $this->record($context, $tool, $arguments, $startedAt, ActivityStatus::Failed, null);

            throw $error;
        }

        $status = $result->isError ? ActivityStatus::Failed : ActivityStatus::Completed;
        $this->record($context, $tool, $arguments, $startedAt, $status, $result->forAi);

        return $result;
    }

    /** @param array<string, mixed> $arguments */
    private function record(
        ToolContext $context,
        string $tool,
        array $arguments,
        CarbonImmutable $startedAt,
        ActivityStatus $status,
        ?string $output,
    ): void {
        if ($this->sink === null) {
            return;
        }

        $this->sink->record($context, new ActivityEvent(
            id: (string) Str::uuid(),
            agentId: $context->agentId,
            parentAgentId: $context->role === AgentRole::Subagent ? self::MAIN_AGENT_ID : null,
            type: ActivityType::ToolCall,
            title: __('minepilot::tools.activity.title', ['tool' => $tool]),
            status: $status,
            startedAt: $startedAt,
            endedAt: $this->clock->now(),
            input: $this->shorten((string) json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            output: $output === null ? null : $this->shorten($output),
        ));
    }

    private function shorten(string $text): string
    {
        $limit = (int) config('minepilot.tool_activity_io_max_chars');

        return mb_substr($this->redactor->redactText($text), 0, $limit);
    }
}
