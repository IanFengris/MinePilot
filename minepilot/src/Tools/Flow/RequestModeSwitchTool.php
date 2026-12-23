<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Flow;

use Illuminate\Support\Str;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;
use MinePilot\Tools\Contracts\Tool;
use MinePilot\Tools\ToolActivity;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;

/**
 * request_mode_switch: in Ask mode the AI may offer to switch to Agent mode. It only creates a pending
 * "mode_switch" request for the user to answer. SECURITY: it never changes the mode itself; only
 * ChatService::answerModeSwitch(), called from the user's click, can (plan rule 7).
 */
final class RequestModeSwitchTool implements Tool
{
    public const NAME = 'request_mode_switch';

    /** Key of the pending payload that holds the mode the AI asks for. */
    public const PAYLOAD_TO = 'to';

    /** Key of the pending payload that holds the reason shown to the user. */
    public const PAYLOAD_REASON = 'reason';

    public function __construct(
        private readonly SecretRedactor $redactor,
        private readonly Clock $clock,
        private readonly ?ToolActivity $activity = null,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::chat.tools.request_mode_switch.description');
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                self::PAYLOAD_TO => [
                    'type' => 'string',
                    'enum' => [ChatMode::Agent->value],
                    'description' => __('minepilot::chat.tools.request_mode_switch.to'),
                ],
                self::PAYLOAD_REASON => [
                    'type' => 'string',
                    'description' => __('minepilot::chat.tools.request_mode_switch.reason'),
                ],
            ],
            'required' => [self::PAYLOAD_TO, self::PAYLOAD_REASON],
        ];
    }

    /** Ask mode and the main agent only: a subagent can never ask the user anything. */
    public function isAvailable(ChatMode $mode, AgentRole $role): bool
    {
        return $mode === ChatMode::Ask && $role === AgentRole::Main;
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
        if (($arguments[self::PAYLOAD_TO] ?? null) !== ChatMode::Agent->value) {
            return new ToolResult(__('minepilot::chat.tools.request_mode_switch.invalid_target'), true);
        }

        $reason = is_string($arguments[self::PAYLOAD_REASON] ?? null) ? $arguments[self::PAYLOAD_REASON] : '';
        $reason = mb_substr($this->redactor->redactText($reason), 0, (int) config('minepilot.tool_reason_max_chars'));

        return new ToolResult(
            __('minepilot::chat.tools.request_mode_switch.waiting'),
            false,
            new PendingInteraction(
                (string) Str::uuid(),
                PendingType::ModeSwitch,
                [self::PAYLOAD_TO => ChatMode::Agent->value, self::PAYLOAD_REASON => $reason],
                $this->clock->now(),
            ),
        );
    }
}
