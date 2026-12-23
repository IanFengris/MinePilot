<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Agents;

use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Bus\Dispatcher;
use MinePilot\Agents\ActivityEvents;
use MinePilot\Agents\SubagentCompletion;
use MinePilot\Agents\SubagentEvents;
use MinePilot\Agents\SubagentFinisher;
use MinePilot\Agents\SubagentLoop;
use MinePilot\Agents\SubagentReportBuilder;
use MinePilot\Agents\SubagentRunner;
use MinePilot\Agents\Contracts\SubagentStepper;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\JobHeartbeat;
use MinePilot\Security\RedactionRules;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;
use MinePilot\Tests\Fakes\RecordingResumesAgent;

/** Wires the real subagent classes around an array-cache ConversationStore and fakes for stepper and resume. */
final class SubagentFixtures
{
    public const USER_ID = 7;
    public const SERVER_ID = 3;

    public readonly ConversationStore $store;
    public readonly SubagentEvents $events;
    public readonly SubagentRunner $runner;
    public readonly SubagentReportBuilder $reports;
    public readonly RecordingResumesAgent $resumes;
    public readonly SubagentFinisher $finisher;
    public readonly SecretRedactor $redactor;
    public readonly SubagentCompletion $completion;
    public readonly JobHeartbeat $heartbeat;

    public function __construct()
    {
        config([
            'cache.default' => 'array',
            'minepilot.subagent_max_per_call' => 8,
            'minepilot.subagent_max_steps' => 5,
            'minepilot.subagent_text_max_chars' => 4000,
            'minepilot.subagent_report_max_chars' => 20000,
            'minepilot.subagent_job_timeout_seconds' => 600,
            'minepilot.conversation_ttl_minutes' => 60,
        ]);
        Cache::flush();

        $clock = new Clock();
        $this->store = new ConversationStore($clock);
        $this->redactor = new SecretRedactor(new RedactionRules());
        $this->events = new SubagentEvents($clock, $this->redactor);
        $this->reports = new SubagentReportBuilder($this->events, $this->redactor);
        $this->resumes = new RecordingResumesAgent();
        $this->finisher = new SubagentFinisher($this->store, $this->reports, $this->resumes, $clock, new ActivityEvents($clock, $this->redactor));
        // Resolved after a Bus::fake() or Queue::fake() of the test, so the fake receives the jobs.
        $bus = app(Dispatcher::class);
        $this->completion = new SubagentCompletion($bus, $this->finisher);
        $this->runner = new SubagentRunner($this->events, $this->completion, $bus, $this->store, $clock);
        $this->heartbeat = new JobHeartbeat();
    }

    public function loop(SubagentStepper $stepper): SubagentLoop
    {
        return new SubagentLoop($this->store, $stepper, $this->events, new Clock());
    }

    /** A running Agent-mode conversation, as it is while the main agent waits for subagents. */
    public function running(): ConversationState
    {
        return $this->store->update(self::USER_ID, self::SERVER_ID, static function (ConversationState $s): void {
            $s->mode = ChatMode::Agent;
            $s->runStatus = RunStatus::Running;
        });
    }
}
