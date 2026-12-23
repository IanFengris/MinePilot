<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\MessageRole;
use MinePilot\Security\SecretRedactor;
use MinePilot\Security\UntrustedContent;

/**
 * Turns the finished subagents of one batch into the text of the single tool result the main agent reads.
 * Every report is redacted and wrapped as untrusted data, because it is derived from server files and the
 * web. Never decides anything and never reads the server.
 */
final class SubagentReportBuilder
{
    public function __construct(private readonly SubagentEvents $events, private readonly SecretRedactor $redactor)
    {
    }

    /**
     * @param  list<string>  $agentIds
     * @return list<SubagentReport>
     */
    public function collect(ConversationState $state, string $token, array $agentIds): array
    {
        $reports = [];
        foreach ($agentIds as $agentId) {
            $event = $this->events->find($state, $this->events->eventId($token, $agentId));
            $heading = $event?->title ?? $agentId;
            $status = $event?->status ?? ActivityStatus::Failed;

            $reports[] = match ($status) {
                ActivityStatus::Completed => new SubagentReport($agentId, $heading, $this->lastAnswer($state, $agentId), false),
                ActivityStatus::Cancelled => new SubagentReport($agentId, $heading, __('minepilot::agents.report.stopped'), true),
                default => new SubagentReport($agentId, $heading, __('minepilot::agents.report.failed', [
                    'reason' => $event?->output ?? __('minepilot::agents.report.unfinished'),
                ]), true),
            };
        }

        return $reports;
    }

    /** @param list<SubagentReport> $reports */
    public function format(string $token, array $reports): string
    {
        $limit = (int) config('minepilot.subagent_report_max_chars');
        $blocks = [__('minepilot::agents.report.intro', ['count' => count($reports)])];
        foreach ($reports as $report) {
            $text = Str::limit($this->redactor->redactText($report->heading."\n".$report->text), $limit);
            $blocks[] = UntrustedContent::wrap('subagent '.$report->agentId, $text);
        }

        return SubagentMarkers::done($token)."\n".implode("\n\n", $blocks);
    }

    private function lastAnswer(ConversationState $state, string $agentId): string
    {
        foreach (array_reverse($state->subagents[$agentId] ?? []) as $message) {
            if ($message->role === MessageRole::Assistant && trim($message->text) !== '') {
                return $message->text;
            }
        }

        return __('minepilot::agents.report.empty');
    }
}
