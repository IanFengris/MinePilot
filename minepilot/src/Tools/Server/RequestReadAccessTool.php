<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use Illuminate\Support\Str;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\PendingType;
use MinePilot\Support\Clock;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;

/**
 * request_read_access: asks the user to allow reading paths (plan 8.3). Normalizes each path, drops paths the
 * user cannot read anyway and returns a pending read_request. Main agent only (subagents report instead).
 * Never grants anything itself: only ChatService, from a user click, adds a ReadGrant.
 */
final class RequestReadAccessTool extends ReadOnlyTool
{
    public const NAME = 'request_read_access';

    public function __construct(
        ToolSupport $support,
        private readonly ReadAuthorizer $reads,
        private readonly Clock $clock,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.request_read_access.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'paths' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'minItems' => 1,
                    'maxItems' => (int) config('minepilot.tool_read_request_max_paths'),
                    'description' => __('minepilot::tools.request_read_access.paths'),
                ],
                'reason' => ['type' => 'string', 'description' => __('minepilot::tools.request_read_access.reason')],
            ],
            'required' => ['paths', 'reason'],
        ];
    }

    /** @return list<AgentRole> */
    protected function allowedRoles(): array
    {
        return [AgentRole::Main];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $requested = array_slice(
            $this->requiredStringList($arguments, 'paths'),
            0,
            (int) config('minepilot.tool_read_request_max_paths'),
        );
        $reason = $this->requiredString($arguments, 'reason');

        $paths = [];
        $dropped = [];
        foreach ($requested as $path) {
            $normalized = $this->reads->readablePath($context, $path);
            if ($normalized === null) {
                $dropped[] = $path;
            } else {
                $paths[] = $normalized;
            }
        }
        $paths = array_values(array_unique($paths));

        if ($paths === []) {
            return $this->support->error(__('minepilot::tools.errors.no_readable_paths'));
        }

        $missing = array_values(array_filter($paths, static fn (string $p): bool => ! $context->state->hasReadGrant($p)));
        if ($missing === []) {
            return $this->support->result(__('minepilot::tools.request_read_access.already_granted', ['paths' => implode(', ', $paths)]));
        }

        return $this->pending($missing, $dropped, $reason);
    }

    /**
     * @param  list<string>  $paths
     * @param  list<string>  $dropped
     */
    private function pending(array $paths, array $dropped, string $reason): ToolResult
    {
        $text = __('minepilot::tools.request_read_access.waiting', ['paths' => implode(', ', $paths)]);
        if ($dropped !== []) {
            $text .= "\n".__('minepilot::tools.request_read_access.dropped', ['paths' => implode(', ', $dropped)]);
        }

        $reason = mb_substr(
            $this->support->redactor->redactText($reason),
            0,
            (int) config('minepilot.tool_reason_max_chars'),
        );

        return new ToolResult(
            $this->support->truncate($this->support->redactor->redactText($text)),
            pending: new PendingInteraction(
                (string) Str::uuid(),
                PendingType::ReadRequest,
                ['paths' => $paths, 'reason' => $reason, 'dropped' => $dropped],
                $this->clock->now(),
            ),
        );
    }
}
