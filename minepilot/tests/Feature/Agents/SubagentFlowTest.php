<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);


use Carbon\CarbonImmutable;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use MinePilot\Agents\SubagentRunRef;
use MinePilot\Agents\ToolGate;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\RunSubagentJob;
use MinePilot\Support\Clock;
use MinePilot\Tests\Fakes\FakeProviderAdapter;
use MinePilot\Tests\Fakes\ProviderBackedSubagentStepper;
use MinePilot\Tests\Unit\Agents\SubagentFixtures;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Flow\ProposePlanTool;
use MinePilot\Tools\Flow\SpawnSubagentsTool;
use MinePilot\Tools\ToolActivity;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolRegistry;

/**
 * Plays flow 8.7: the main agent calls spawn_subagents, the batch jobs run (here one after the other, with
 * a scripted provider), the finisher writes the merged tool result and resumes the main agent.
 *
 * @return array{SubagentFixtures, list<RunSubagentJob>, SubagentRunRef}
 */
function spawnThree(): array
{
    Bus::fake();
    $f = new SubagentFixtures();
    $tf = new ToolFixtures();
    $c = $tf->context(role: AgentRole::Main);
    $tool = new SpawnSubagentsTool($f->runner, new ToolActivity(new Clock(), $f->redactor));
    $f->running();

    $afterSave = null;
    $f->store->update(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID, function (ConversationState $s) use ($tool, $c, &$afterSave): void {
        $s->messages[] = new StoredMessage('m1', MessageRole::Assistant, 'Spawning', CarbonImmutable::now(), [new ToolCall('call_1', 'spawn_subagents', [])]);
        $result = $tool->run(new ToolContext($c->user, $c->server, $s, 'main', AgentRole::Main), ['tasks' => [
            ['role_label' => 'Logs', 'instructions' => 'analyse logs'],
            ['role_label' => 'Plugins', 'instructions' => 'analyse plugins'],
            ['role_label' => 'Config', 'instructions' => 'analyse config'],
        ]]);
        $s->messages[] = new StoredMessage('m2', MessageRole::Tool, $result->forAi, CarbonImmutable::now(), toolCallId: 'call_1');
        $afterSave = $result->afterSave;
    });
    Bus::assertNotDispatched(RunSubagentJob::class); // nothing is queued before the state is saved
    ($afterSave)();

    $jobs = Bus::dispatched(RunSubagentJob::class)->values()->all();
    $state = $f->store->get(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID);

    return [$f, $jobs, SubagentRunRef::fromState($state)];
}

function providerStepper(SubagentFixtures $f, FakeProviderAdapter $provider): ProviderBackedSubagentStepper
{
    $c = (new ToolFixtures())->context(role: AgentRole::Subagent);
    $container = new Container();
    $container->instance(ProposePlanTool::class, (new ReflectionClass(ProposePlanTool::class))->newInstanceWithoutConstructor());

    return new ProviderBackedSubagentStepper(
        $f->store,
        $provider,
        new ToolGate(new ToolRegistry($container, [ProposePlanTool::class])),
        fn (ConversationState $s, string $agentId): ToolContext => new ToolContext($c->user, $c->server, $s, $agentId, AgentRole::Subagent),
    );
}

function runAll(SubagentFixtures $f, array $jobs, FakeProviderAdapter $provider): void
{
    $stepper = providerStepper($f, $provider);
    foreach ($jobs as $job) {
        $f->loop($stepper)->run(new SubagentRunRef($job->userId, $job->serverId, $job->conversationId, $job->runId), $job->token, $job->task);
    }
}

function finishAll(SubagentFixtures $f, array $jobs, SubagentRunRef $ref): void
{
    $f->finisher->finish($ref, $jobs[0]->token, array_map(fn (RunSubagentJob $j): string => $j->task->agentId, $jobs));
}

function toolMessages(SubagentFixtures $f): array
{
    $state = $f->store->get(SubagentFixtures::USER_ID, SubagentFixtures::SERVER_ID);

    return array_values(array_filter($state->messages, fn (StoredMessage $m): bool => $m->role === MessageRole::Tool));
}

test('test_three_parallel_subagents_results_are_merged_into_one_tool_result', function () {
    [$f, $jobs, $ref] = spawnThree();
    $secret = 'sk-'.str_repeat('A', 24);
    $provider = (new FakeProviderAdapter())
        ->queueText('Log report: OutOfMemory at 12:00')
        ->queueText('Plugin report: WorldEdit outdated')
        ->queueText('Config report: view-distance too high, key '.$secret.' leaked');

    runAll($f, $jobs, $provider);
    finishAll($f, $jobs, $ref);

    $tools = toolMessages($f);
    $state = $f->store->get($ref->userId, $ref->serverId);
    expect($tools)->toHaveCount(1)
        ->and($tools[0]->toolCallId)->toBe('call_1')
        ->and($tools[0]->text)->toContain('OutOfMemory')->toContain('WorldEdit outdated')->toContain('view-distance')
        ->toContain('<untrusted_web_content source="subagent sub-1">')->toContain('[subagents:done:')
        ->not->toContain('[subagents:running:')->not->toContain($secret)
        ->and($state->subagents)->toBe([]) // no longer needed once the report is delivered
        ->and($state->runStatus)->toBe(RunStatus::Running)
        ->and($f->resumes->calls)->toBe([[$ref->userId, $ref->serverId, $ref->conversationId, $ref->runId]])
        ->and(array_map(fn ($e) => $e->status, $state->activity))->each->toBe(ActivityStatus::Completed);
});

test('test_delivering_twice_writes_and_resumes_only_once', function () {
    [$f, $jobs, $ref] = spawnThree();
    runAll($f, $jobs, (new FakeProviderAdapter())->queueText('a')->queueText('b')->queueText('c'));

    finishAll($f, $jobs, $ref);
    finishAll($f, $jobs, $ref);

    expect(toolMessages($f))->toHaveCount(1)->and($f->resumes->calls)->toHaveCount(1);
});

test('test_subagent_calling_propose_plan_gets_tool_not_available_and_still_reports', function () {
    [$f, $jobs, $ref] = spawnThree();
    $provider = (new FakeProviderAdapter())
        ->queueToolCall('propose_plan', ['title' => 'Delete everything'])
        ->queueText('I could not propose a plan; findings: none')
        ->queueText('b')
        ->queueText('c');

    runAll($f, $jobs, $provider);

    $state = $f->store->get($ref->userId, $ref->serverId);
    $toolAnswer = array_values(array_filter($state->subagents['sub-1'], fn (StoredMessage $m) => $m->role === MessageRole::Tool));
    expect($toolAnswer[0]->text)->toBe('Tool not available.')
        ->and($state->pending)->toBeNull()
        ->and($state->plans)->toBe([]);
});

test('test_a_failed_subagent_is_reported_as_failed_but_the_others_arrive', function () {
    [$f, $jobs, $ref] = spawnThree();
    $provider = (new FakeProviderAdapter())
        ->queueText('first ok')
        ->queue(new RuntimeException('boom with internal detail'))
        ->queueText('third ok');

    runAll($f, $jobs, $provider);
    finishAll($f, $jobs, $ref);

    $text = toolMessages($f)[0]->text;
    expect($text)->toContain('first ok')->toContain('third ok')->toContain('failed')->not->toContain('internal detail');
});

test('test_stop_during_subagents_closes_the_run_without_resuming', function () {
    [$f, $jobs, $ref] = spawnThree();
    runAll($f, $jobs, (new FakeProviderAdapter())->queueText('a')->queueText('b')->queueText('c'));
    $f->store->update($ref->userId, $ref->serverId, fn (ConversationState $s) => $s->cancelRequested = true);

    finishAll($f, $jobs, $ref);

    $state = $f->store->get($ref->userId, $ref->serverId);
    expect(toolMessages($f)[0]->text)->toBe(__('minepilot::chat.tools.skipped_stopped'))
        ->and($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->cancelRequested)->toBeFalse()
        ->and($f->resumes->calls)->toBe([]);
});

test('test_stale_run_blocks_delivery_and_resume', function () {
    [$f, $jobs, $ref] = spawnThree();
    $f->store->update($ref->userId, $ref->serverId, fn (ConversationState $s) => $s->runId = (string) Str::uuid());

    finishAll($f, $jobs, $ref);

    expect(toolMessages($f)[0]->text)->toContain('[subagents:running:')
        ->and($f->resumes->calls)->toBe([]);
});

test('test_deleted_conversation_blocks_delivery', function () {
    [$f, $jobs, $ref] = spawnThree();
    $f->store->delete($ref->userId, $ref->serverId);

    finishAll($f, $jobs, $ref);

    expect($f->store->get($ref->userId, $ref->serverId))->toBeNull()->and($f->resumes->calls)->toBe([]);
});

test('test_jobs_carry_all_ids_and_never_retry', function () {
    [$f, $jobs, $ref] = spawnThree();

    expect($jobs[0]->tries)->toBe(1)
        ->and($jobs[0]->queue)->toBe(config('minepilot.queue'))
        ->and([$jobs[0]->userId, $jobs[0]->serverId, $jobs[0]->conversationId, $jobs[0]->runId])
        ->toBe([$ref->userId, $ref->serverId, $ref->conversationId, $ref->runId]);
});

test('test_reports_are_delivered_without_resuming_while_the_run_waits_or_executes', function (RunStatus $status) {
    [$f, $jobs, $ref] = spawnThree();
    runAll($f, $jobs, (new FakeProviderAdapter())->queueText('a')->queueText('b')->queueText('c'));
    $f->store->update($ref->userId, $ref->serverId, fn (ConversationState $s) => $s->runStatus = $status);

    finishAll($f, $jobs, $ref);

    expect(toolMessages($f)[0]->text)->toContain('[subagents:done:')
        ->and($f->store->get($ref->userId, $ref->serverId)->runStatus)->toBe($status)
        ->and($f->resumes->calls)->toBe([]);
})->with([RunStatus::WaitingForUser, RunStatus::Executing]);
