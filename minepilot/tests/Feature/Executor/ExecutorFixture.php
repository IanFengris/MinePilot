<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Executor;

use App\Models\Server;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\RunStatus;
use MinePilot\Enums\StepType;
use MinePilot\Jobs\Contracts\ResumesAgent;
use MinePilot\Jobs\ExecutePlanJob;
use MinePilot\Models\EggMapping;
use MinePilot\Plans\Execution\ExecutionRequest;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanExecutor;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepHandlerRegistry;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Fakes\RecordingResumesAgent;

/** Builds an approved plan inside a stored conversation on a fake server, ready for PlanExecutor. */
final class ExecutorFixture
{
    public Server $server;

    public User $user;

    public FakeServerGateway $gateway;

    public ConversationStore $store;

    public ExecutionRequest $request;

    public string $executionId;

    public string $planHash;

    /**
     * @param  User|null  $actor  user that runs the plan; defaults to the server owner (has every permission)
     */
    public function __construct(?User $actor = null, ?string $planHash = null)
    {
        config(['cache.default' => 'array']);
        Cache::flush();
        Storage::fake('local');

        $this->server = Server::factory()->create();
        EggMapping::factory()->create(['egg_id' => $this->server->egg_id, 'enabled' => true]);
        $this->user = $actor ?? User::query()->findOrFail($this->server->owner_id);
        $this->gateway = new FakeServerGateway();
        app()->instance(ServerGateway::class, $this->gateway);
        // The sync queue would run the woken agent inline and overwrite the run status and last message.
        app()->instance(ResumesAgent::class, new RecordingResumesAgent());
        $this->store = app(ConversationStore::class);
        $this->executionId = (string) Str::uuid();
        $this->planHash = $planHash ?? hash('sha256', (string) Str::uuid());
    }

    /** @param list<PlanStep> $steps */
    public function approve(array $steps): self
    {
        $state = $this->store->update($this->user->id, $this->server->id, function (ConversationState $s) use ($steps): void {
            $s->plans['plan-1'] = new Plan(
                'plan-1',
                'Test plan',
                $steps,
                [],
                PlanStatus::Approved,
                $this->planHash,
                [],
                $this->user->id,
                CarbonImmutable::now(),
                $this->executionId,
            );
            $s->runStatus = RunStatus::Executing;
        });
        $this->request = new ExecutionRequest(
            $this->user->id,
            $this->server->id,
            $state->id,
            $state->runId,
            'plan-1',
            $this->planHash,
            $this->executionId,
        );

        return $this;
    }

    /** The step as it is stored in a real plan: with the preview and base hash of the server's current state. */
    public function previewed(StepType $type, array $params): PlanStep
    {
        $step = new PlanStep(0, $type, $params, 'r', RiskLevel::Low);

        return $step->withPreview(app(StepHandlerRegistry::class)->get($type)->preview($step, $this->server));
    }

    public static function writeStep(int $index, string $path, string $content, ?string $oldContent): PlanStep
    {
        return new PlanStep(
            $index,
            StepType::FileWrite,
            ['path' => $path, 'content' => $content],
            'test',
            RiskLevel::Low,
            null,
            $oldContent === null ? null : hash('sha256', $oldContent),
        );
    }

    public function run(?ExecutionRequest $request = null): void
    {
        app(PlanExecutor::class)->execute($request ?? $this->request);
    }

    public function job(): ExecutePlanJob
    {
        $r = $this->request;

        return new ExecutePlanJob($r->userId, $r->serverId, $r->conversationId, $r->runId, $r->planId, $r->planHash, $r->executionId);
    }

    public function state(): ConversationState
    {
        return $this->store->get($this->user->id, $this->server->id);
    }

    public function lastMessage(): string
    {
        $messages = $this->state()->messages;

        return $messages === [] ? '' : $messages[array_key_last($messages)]->text;
    }

    public function planStatus(): PlanStatus
    {
        return $this->state()->plans['plan-1']->status;
    }
}
