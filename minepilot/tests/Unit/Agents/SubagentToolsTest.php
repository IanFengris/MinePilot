<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);


use MinePilot\Jobs\RunSubagentJob;
use MinePilot\Agents\DelegationPolicy;
use MinePilot\Agents\ToolGate;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Support\PromptLibrary;
use MinePilot\Tests\Unit\Agents\SubagentFixtures;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Contracts\Tool;
use MinePilot\Tools\Flow\ProposePlanTool;
use MinePilot\Tools\Flow\SpawnSubagentsTool;
use MinePilot\Tools\Server\RequestReadAccessTool;
use MinePilot\Tools\ToolActivity;
use MinePilot\Support\Clock;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolRegistry;
use MinePilot\Tools\Server\ReadFileTool;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Bus;

/** A tool class instance without running its constructor; enough to ask isAvailable(). */
function bareTool(string $class): Tool
{
    return (new ReflectionClass($class))->newInstanceWithoutConstructor();
}

function spawnTool(SubagentFixtures $f): SpawnSubagentsTool
{
    return new SpawnSubagentsTool($f->runner, new ToolActivity(new Clock(), $f->redactor));
}

function mainContext(SubagentFixtures $f, ToolFixtures $tf): ToolContext
{
    $c = $tf->context(role: AgentRole::Main);

    return new ToolContext($c->user, $c->server, $f->running(), 'main', AgentRole::Main);
}

test('test_spawn_tool_is_main_role_only_in_both_modes', function () {
    $tool = bareTool(SpawnSubagentsTool::class);

    expect($tool->isAvailable(ChatMode::Ask, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Main))->toBeTrue()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Subagent))->toBeFalse()
        ->and($tool->isAvailable(ChatMode::Ask, AgentRole::Reviewer))->toBeFalse();
});

test('test_subagent_cannot_use_propose_plan_spawn_or_request_tools', function () {
    foreach ([ProposePlanTool::class, SpawnSubagentsTool::class, RequestReadAccessTool::class] as $class) {
        expect(bareTool($class)->isAvailable(ChatMode::Agent, AgentRole::Subagent))->toBeFalse($class);
    }
    expect(bareTool(ReadFileTool::class)->isAvailable(ChatMode::Agent, AgentRole::Subagent))->toBeTrue();
});

test('test_tool_gate_answers_tool_not_available_for_a_subagent_calling_propose_plan', function () {
    $f = new SubagentFixtures();
    $tf = new ToolFixtures();
    $container = new Container();
    $container->instance(ProposePlanTool::class, bareTool(ProposePlanTool::class));
    $gate = new ToolGate(new ToolRegistry($container, [ProposePlanTool::class]));
    $c = $tf->context(role: AgentRole::Subagent);
    $c->state->mode = ChatMode::Agent;

    $result = $gate->run($c, 'propose_plan', ['title' => 'x']);
    $unknown = $gate->run($c, 'does_not_exist', []);

    expect($result->isError)->toBeTrue()->and($result->forAi)->toBe('Tool not available.')
        ->and($result->pending)->toBeNull()
        ->and($unknown->forAi)->toBe('Tool not available.');
});

test('test_spawn_tool_dispatches_one_batch_with_a_job_per_task', function () {
    Bus::fake();
    $f = new SubagentFixtures();
    $tf = new ToolFixtures();
    $context = mainContext($f, $tf);

    $result = spawnTool($f)->run($context, ['tasks' => [
        ['role_label' => 'Logs', 'instructions' => 'read logs', 'paths_hint' => ['logs']],
        ['role_label' => 'Plugins', 'instructions' => 'check plugins'],
        ['instructions' => 'check config'],
    ]]);

    expect($result->isError)->toBeFalse()->and($result->forAi)->toContain('sub-1, sub-2, sub-3')->toContain('[subagents:running:');
    Bus::assertNotDispatched(RunSubagentJob::class);
    ($result->afterSave)();
    Bus::assertDispatchedTimes(RunSubagentJob::class, 3);
    expect($context->state->activity)->toHaveCount(3)
        ->and($context->state->activity[2]->agentId)->toBe('sub-3')
        ->and($f->runner->isWaiting($context->state))->toBeTrue();
});

test('test_spawn_tool_guards_task_count_and_repeated_spawn', function () {
    Bus::fake();
    $f = new SubagentFixtures();
    config(['minepilot.subagent_max_per_call' => 2]);
    $context = mainContext($f, new ToolFixtures());
    $tasks = array_fill(0, 3, ['role_label' => 'A', 'instructions' => 'x']);

    expect(spawnTool($f)->run($context, ['tasks' => $tasks])->isError)->toBeTrue()
        ->and(spawnTool($f)->run($context, ['tasks' => []])->isError)->toBeTrue()
        ->and(spawnTool($f)->run($context, ['tasks' => [['role_label' => 'A']]])->isError)->toBeTrue()
        ->and(spawnTool($f)->run($context, ['tasks' => 'nope'])->isError)->toBeTrue();
    Bus::assertNothingDispatched();

    expect(spawnTool($f)->run($context, ['tasks' => [$tasks[0]]])->isError)->toBeFalse()
        ->and(spawnTool($f)->run($context, ['tasks' => [$tasks[0]]])->isError)->toBeTrue();
});

test('test_spawn_tool_refuses_a_subagent_caller', function () {
    Bus::fake();
    $f = new SubagentFixtures();
    $c = (new ToolFixtures())->context(role: AgentRole::Subagent);

    expect(spawnTool($f)->run($c, ['tasks' => [['role_label' => 'A', 'instructions' => 'x']]])->isError)->toBeTrue();
    Bus::assertNothingDispatched();
});

test('test_delegation_policy_text_only_for_the_main_agent', function () {
    $policy = new DelegationPolicy(new PromptLibrary());

    expect($policy->instruction(AgentRole::Main))->toContain('spawn_subagents')
        ->and($policy->instruction(AgentRole::Subagent))->toBe('')
        ->and($policy->instruction(AgentRole::Reviewer))->toBe('');
});

test('test_subagent_prompt_is_read_only_and_reports_missing_access', function () {
    $prompt = (new PromptLibrary())->get('subagent');

    expect($prompt)->toContain('need access to')->toContain('read-only');
});
