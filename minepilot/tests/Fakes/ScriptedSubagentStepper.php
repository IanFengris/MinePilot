<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use Closure;
use MinePilot\Agents\Contracts\SubagentStepper;
use MinePilot\Agents\StepOutcome;

/** Test double: returns scripted outcomes per agent (default Done) and records every call. */
final class ScriptedSubagentStepper implements SubagentStepper
{
    /** @var list<string> agent ids, one entry per step call */
    public array $calls = [];

    /** @var array<string, list<StepOutcome>> */
    private array $script = [];

    /** @param Closure(string): void|null $onStep runs before the outcome is returned (e.g. to append messages) */
    public function __construct(private readonly ?Closure $onStep = null)
    {
    }

    public function script(string $agentId, StepOutcome ...$outcomes): self
    {
        $this->script[$agentId] = array_values($outcomes);

        return $this;
    }

    public function step(int $userId, int $serverId, string $conversationId, string $runId, string $agentId): StepOutcome
    {
        $this->calls[] = $agentId;
        if ($this->onStep !== null) {
            ($this->onStep)($agentId);
        }

        $queue = $this->script[$agentId] ?? [];
        $next = array_shift($queue);
        $this->script[$agentId] = $queue;

        return $next ?? StepOutcome::Done;
    }
}
