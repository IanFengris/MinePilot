<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Flow;

use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\PlanService;
use MinePilot\Plans\PlanStepSchemas;
use MinePilot\Support\Clock;
use MinePilot\Tools\Contracts\Tool;
use MinePilot\Tools\ToolActivity;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Web\TrustedUrls;

/**
 * propose_plan: the only way the AI can ask for changes. It stores a plan awaiting approval and pauses
 * the turn. It cannot approve anything and never touches the server (PlanService only reads it).
 */
final class ProposePlanTool implements Tool
{
    /** Keys of the pending payload the UI reads. */
    public const PAYLOAD_PLAN_ID = 'plan_id';
    public const PAYLOAD_HASH = 'hash';

    public function __construct(
        private readonly PlanService $plans,
        private readonly PlanStepSchemas $schemas,
        private readonly Clock $clock,
        private readonly ?ToolActivity $activity = null,
    ) {
    }

    public function name(): string
    {
        return 'propose_plan';
    }

    public function description(): string
    {
        return __('minepilot::plans.tool.description');
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return $this->schemas->planSchema();
    }

    public function isAvailable(ChatMode $mode, AgentRole $role): bool
    {
        return $mode === ChatMode::Agent && $role === AgentRole::Main;
    }

    /** @param array<string, mixed> $arguments */
    public function run(ToolContext $context, array $arguments): ToolResult
    {
        return $this->activity === null
            ? $this->handle($context, $arguments)
            : $this->activity->track($context, $this->name(), $arguments, fn (): ToolResult => $this->handle($context, $arguments));
    }

    /** @param array<string, mixed> $arguments */
    private function handle(ToolContext $context, array $arguments): ToolResult
    {
        // SECURITY: before the plan is built, because building it already requests a direct_url.
        if ($this->namesUntrustedUrl($context->state, $arguments)) {
            return new ToolResult(__('minepilot::plans.tool.rejected', ['reason' => __('minepilot::web.errors.url_not_trusted')]), true);
        }

        try {
            $plan = $this->plans->createFromProposal(
                $context->user,
                $context->server,
                $arguments,
                ConversationRef::of($context->state),
            );
        } catch (MinePilotException $e) {
            return new ToolResult(__('minepilot::plans.tool.rejected', ['reason' => $e->userMessage()]), true);
        }

        $text = __('minepilot::plans.tool.proposed', ['title' => $plan->title]);
        if ($plan->reviewerNotes !== []) {
            $text .= ' '.__('minepilot::plans.tool.reviewer_notes', ['notes' => implode(' | ', $plan->reviewerNotes)]);
        }

        return new ToolResult($text, false, new PendingInteraction(
            (string) Str::uuid(),
            PendingType::Plan,
            [self::PAYLOAD_PLAN_ID => $plan->id, self::PAYLOAD_HASH => $plan->hash],
            $this->clock->now(),
        ));
    }

    /** @param array<string, mixed> $arguments raw, not validated yet */
    private function namesUntrustedUrl(ConversationState $state, array $arguments): bool
    {
        foreach (is_array($arguments['steps'] ?? null) ? $arguments['steps'] : [] as $step) {
            $params = is_array($step) && ($step['type'] ?? null) === StepType::ContentInstall->value ? ($step['params'] ?? null) : null;
            // Whatever "source" says: the database may match it loosely. No other source has a URL as project id.
            $project = is_array($params) ? ($params['project_id'] ?? null) : null;
            if (is_string($project) && str_contains($project, '://') && ! TrustedUrls::allows($state, $project)) {
                return true;
            }
        }

        return false;
    }
}
