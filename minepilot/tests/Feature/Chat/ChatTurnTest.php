<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Agents\AgentOrchestrator;
use MinePilot\Agents\ProviderSource;
use MinePilot\Agents\StepOutcome;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\StopReason;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\ProviderType;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Jobs\RunAgentStepJob;
use MinePilot\Models\AiConnection;
use MinePilot\Plans\ConversationRef;
use MinePilot\Support\CacheKeys;
use Illuminate\Support\Facades\Cache;
use MinePilot\Tests\Fakes\FakeProviderAdapter;
use MinePilot\Tests\Feature\Chat\ChatFixture as F;
use MinePilot\Tests\Feature\Chat\FakeProviderSource;

test('test_text_only_turn_stores_both_messages_and_ends_idle', function () {
    $f = F::make();
    $f->adapter->queueText('Hello there');

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    $state = $f->state();
    expect($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->messages)->toHaveCount(2)
        ->and($state->messages[0]->role)->toBe(MessageRole::User)
        ->and($state->messages[1]->text)->toBe('Hello there')
        ->and($state->messages[1]->usage?->inputTokens)->toBe(10)
        ->and($state->usageByAgent['main']->outputTokens)->toBe(5);
    expect($f->adapter->requests)->toHaveCount(1)
        ->and($f->adapter->requests[0]->model)->toBe('test-model')
        ->and($f->adapter->requests[0]->systemPrompt)->toContain('MinePilot assistant', 'Mode: Ask');
});

test('test_ai_call_is_recorded_as_a_finished_activity_event_with_usage', function () {
    $f = F::make();
    $f->adapter->queueText('ok');

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    $events = array_values(array_filter($f->state()->activity, fn ($e) => $e->type === ActivityType::AiCall));
    expect($events)->toHaveCount(1)
        ->and($events[0]->status->isFinished())->toBeTrue()
        ->and($events[0]->usage?->total())->toBe(15);
});

test('test_tool_call_pauses_for_the_user_and_resumes_after_the_answer', function () {
    $f = F::make();
    $f->adapter->queueToolCall('request_read_access', ['paths' => ['server.properties'], 'reason' => 'check'], id: 'call_1');
    $f->adapter->queueText('The view distance is 10.');

    $f->chat()->sendMessage($f->user, $f->server, 'What is my view distance?');

    $waiting = $f->state();
    expect($waiting->runStatus)->toBe(RunStatus::WaitingForUser)
        ->and($waiting->pending?->type)->toBe(PendingType::ReadRequest)
        ->and($waiting->pending?->toolCallId)->toBe('call_1')
        ->and($waiting->hasReadGrant('server.properties'))->toBeFalse()
        ->and($f->adapter->requests)->toHaveCount(1); // nothing runs while waiting

    $f->chat()->answerReadRequest($f->user, $f->server, ConversationRef::of($waiting), $waiting->pending->id, true);

    $done = $f->state();
    expect($done->runStatus)->toBe(RunStatus::Idle)
        ->and($done->pending)->toBeNull()
        ->and($done->hasReadGrant('server.properties'))->toBeTrue()
        ->and($done->messages)->toHaveCount(4)
        ->and($done->messages[2]->role)->toBe(MessageRole::Tool)
        ->and($done->messages[2]->toolCallId)->toBe('call_1')
        ->and($done->messages[3]->text)->toBe('The view distance is 10.');
});

test('test_denied_read_request_adds_no_grant_but_still_resumes', function () {
    $f = F::make();
    $f->adapter->queueToolCall('request_read_access', ['paths' => ['server.properties', '.pelican/x'], 'reason' => 'check'], id: 'call_1');
    $f->adapter->queueText('Understood.');
    $f->chat()->sendMessage($f->user, $f->server, 'Look at my settings');
    $waiting = $f->state();

    $f->chat()->answerReadRequest($f->user, $f->server, ConversationRef::of($waiting), $waiting->pending->id, false);

    expect($f->state()->hasReadGrant('server.properties'))->toBeFalse()
        ->and($f->state()->readGrants)->toBe([])
        ->and($f->state()->messages[2]->text)->toContain('denied', 'Not requested', '.pelican/x');
});

test('test_answering_the_same_card_twice_changes_nothing', function () {
    $f = F::make();
    $f->adapter->queueToolCall('request_read_access', ['paths' => ['server.properties'], 'reason' => 'x']);
    $f->adapter->queueText('Done.');
    $f->chat()->sendMessage($f->user, $f->server, 'Read it');
    $waiting = $f->state();
    $ref = ConversationRef::of($waiting);

    $f->chat()->answerReadRequest($f->user, $f->server, $ref, $waiting->pending->id, true);

    expect(fn () => $f->chat()->answerReadRequest($f->user, $f->server, $ref, $waiting->pending->id, true))
        ->toThrow(MinePilot\Exceptions\StalePendingAnswer::class);
    expect($f->adapter->requests)->toHaveCount(2)->and($f->state()->readGrants)->toHaveCount(1);
});

test('test_the_run_continues_through_queue_jobs_without_any_livewire_component', function () {
    // R20: only jobs run here. An unknown tool makes the AI loop once more before it answers.
    $f = F::make();
    $f->adapter->queueToolCall('no_such_tool', [], id: 'call_x');
    $f->adapter->queueText('Finished.');

    $f->chat()->sendMessage($f->user, $f->server, 'Do something');

    $state = $f->state();
    expect($state->runStatus)->toBe(RunStatus::Idle)
        ->and($f->adapter->requests)->toHaveCount(2)
        ->and($state->stepCounter)->toBe(2)
        ->and($state->messages[2]->toolCallId)->toBe('call_x')
        ->and($state->messages[2]->text)->toBe('Tool not available.')
        ->and($state->messages[3]->text)->toBe('Finished.');
});

test('test_ask_mode_offers_no_plan_tool_and_refuses_a_call_to_it', function () {
    $f = F::make();
    $f->adapter->queueToolCall('propose_plan', ['title' => 'x', 'steps' => []], id: 'call_p');
    $f->adapter->queueText('I cannot change things in Ask mode.');

    $f->chat()->sendMessage($f->user, $f->server, 'Delete everything');

    expect($f->toolNames(0))->not->toContain('propose_plan')->toContain('request_mode_switch', 'request_read_access');
    $state = $f->state();
    expect($state->plans)->toBe([])
        ->and($state->messages[2]->text)->toBe('Tool not available.')
        ->and($state->mode)->toBe(ChatMode::Ask);
});

test('test_agent_mode_offers_the_plan_tool_but_not_the_mode_switch', function () {
    $f = F::make();
    $f->chat()->setMode($f->user, $f->server, ChatMode::Agent);
    $f->adapter->queueText('ok');

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    expect($f->toolNames(0))->toContain('propose_plan')->not->toContain('request_mode_switch');
    expect($f->adapter->requests[0]->systemPrompt)->toContain('Mode: Agent');
});

test('test_provider_error_is_shown_and_never_retried', function () {
    $f = F::make();
    $f->adapter->queue(new ProviderError(ProviderError::KIND_RATE_LIMIT));
    $f->adapter->queueText('must stay unused');

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    $state = $f->state();
    expect($state->runStatus)->toBe(RunStatus::Failed)
        ->and($f->adapter->requests)->toHaveCount(1)
        ->and($f->adapter->remaining())->toBe(1)
        ->and($state->messages[1]->text)->toBe((new ProviderError(ProviderError::KIND_RATE_LIMIT))->userMessage());
    $failed = array_values(array_filter($state->activity, fn ($e) => $e->type === ActivityType::AiCall));
    expect($failed[0]->status->value)->toBe('failed');
    expect((new RunAgentStepJob(1, 1, 'c', 'r'))->tries)->toBe(1);
});

test('test_the_user_can_send_continue_after_a_failure', function () {
    $f = F::make();
    $f->adapter->queue(new ProviderError(ProviderError::KIND_UNAVAILABLE));
    $f->adapter->queueText('Back again.');
    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    $f->chat()->sendMessage($f->user, $f->server, 'continue');

    expect($f->state()->runStatus)->toBe(RunStatus::Idle)->and($f->state()->messages)->toHaveCount(4);
});

test('test_step_cap_stops_the_loop_with_a_message', function () {
    $f = F::make();
    config(['minepilot.max_steps_per_turn' => 2]);
    foreach (range(1, 5) as $i) {
        $f->adapter->queueToolCall('no_such_tool', [], id: 'call_'.$i);
    }

    $f->chat()->sendMessage($f->user, $f->server, 'Loop forever');

    $state = $f->state();
    expect($f->adapter->requests)->toHaveCount(2)
        ->and($state->runStatus)->toBe(RunStatus::Idle)
        ->and($state->messages[array_key_last($state->messages)]->text)->toBe(__('minepilot::chat.errors.step_limit'));
});

test('test_a_message_while_the_assistant_works_is_refused', function () {
    $f = F::make();
    $f->store()->update($f->user->id, $f->server->id, fn ($s) => $s->runStatus = RunStatus::Running);

    expect(fn () => $f->chat()->sendMessage($f->user, $f->server, 'Hi'))
        ->toThrow(MinePilot\Exceptions\ChatBusy::class);
});

test('test_sending_without_an_ai_connection_asks_to_connect_one', function () {
    $f = F::make();
    app()->instance(MinePilot\Agents\ProviderSource::class, new MinePilot\Tests\Feature\Chat\FakeProviderSource($f->adapter, null));

    expect(fn () => $f->chat()->sendMessage($f->user, $f->server, 'Hi'))
        ->toThrow(MinePilot\Exceptions\NoAiConnection::class);
    expect($f->store()->get($f->user->id, $f->server->id)?->messages ?? [])->toBe([]);
});

test('test_an_orchestrator_step_with_old_ids_does_nothing', function () {
    $f = F::make();
    $f->adapter->queueText('never used');
    $f->chat()->conversation($f->user, $f->server);

    $outcome = app(AgentOrchestrator::class)->step($f->user->id, $f->server->id, 'old-conversation', 'old-run', 'main', AgentRole::Main);

    expect($outcome)->toBe(StepOutcome::Stopped)->and($f->adapter->requests)->toBe([]);
});

test('test_repeated_tool_call_ids_do_not_lose_the_second_result', function () {
    $f = F::make(); // Ollama numbers its calls from 0 in every answer
    foreach (['old', 'new'] as $text) {
        $f->adapter->queueToolCall('request_read_access', ['wrong' => true], id: 'ollama_call_0');
        $f->adapter->queueText($text);
        $f->chat()->sendMessage($f->user, $f->server, $text);
    }

    $results = array_values(array_filter($f->state()->messages, fn ($m) => $m->role === MessageRole::Tool));
    expect($results)->toHaveCount(2)
        ->and($results[0]->toolCallId)->not->toBe($results[1]->toolCallId)
        ->and($f->state()->messages[5]->toolCalls[0]->id)->toBe($results[1]->toolCallId);
});

test('test_a_provider_with_its_own_search_never_gets_two_web_search_tools', function () {
    $f = F::make();
    $adapter = (new FakeProviderAdapter(nativeWebSearch: true))->queueText('a')->queueText('b');
    $f->useAdapter($adapter);

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');
    config(['minepilot.searxng_url' => 'https://search.example']);
    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    $names = fn (int $i): array => array_map(fn ($tool) => $tool->name, $adapter->requests[$i]->tools);
    expect($adapter->requests[0]->nativeWebSearch)->toBeTrue()->and($names(0))->not->toContain('web_search')->toContain('fetch_page')
        ->and($adapter->requests[1]->nativeWebSearch)->toBeFalse()->and($names(1))->toContain('web_search');
});

test('test_an_answer_cut_at_the_length_limit_says_so', function () {
    $f = F::make();
    $f->adapter->queue(new ChatResponse('', [], new Usage(1, 1), StopReason::MAX_TOKENS));

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    expect($f->state()->messages[1]->text)->toBe(__('minepilot::chat.errors.answer_cut'));
});

test('test_an_empty_answer_says_so', function () {
    $f = F::make();
    $f->adapter->queue(new ChatResponse("\n", [], new Usage(1, 0), StopReason::END_TURN));

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    expect($f->state()->messages[1]->text)->toBe(__('minepilot::chat.errors.no_answer'));
});

test('test_tool_calls_of_a_cut_answer_never_run', function () {
    $f = F::make();
    $f->adapter->queue(new ChatResponse('', [new ToolCall('c1', 'list_directory', ['path' => '/'])], new Usage(1, 1), StopReason::MAX_TOKENS))->queueText('ok');

    $f->chat()->sendMessage($f->user, $f->server, 'Hi');

    expect($f->state()->messages[2]->text)->toBe(__('minepilot::chat.tools.skipped_cut'))
        ->and($f->state()->messages[3]->text)->toBe('ok');
});

test('test_signed_reasoning_is_only_sent_back_to_openrouter_and_only_in_the_same_turn', function (ProviderType $provider, bool $sent) {
    $f = F::make();
    $adapter = (new FakeProviderAdapter())
        ->queue(new ChatResponse('', [new ToolCall('c1', 'list_directory', ['path' => '/'])], new Usage(1, 1), StopReason::TOOL_USE, [], [['data' => 'sig']]))
        ->queueText('ok')->queueText('ok');
    app()->instance(ProviderSource::class, new FakeProviderSource($adapter, new AiConnection(['user_id' => $f->user->id, 'provider' => $provider])));
    Cache::put(CacheKeys::models($f->user->id, $provider->value), [[
        'id' => 'test-model', 'label' => 'Test', 'tier' => 'standard', 'context' => 100000, 'images' => false, 'tools' => true,
    ]], 3600);

    $f->chat()->sendMessage($f->user, $f->server, 'Hi'); // the chat starts with the connection's provider, whatever the state said
    $f->chat()->sendMessage($f->user, $f->server, 'More');

    expect($f->state()->provider)->toBe($provider)
        ->and($adapter->requests[1]->messages[1]->reasoning)->toBe($sent ? [['data' => 'sig']] : [])
        ->and($adapter->requests[2]->messages[1]->reasoning)->toBe([]);
})->with([[ProviderType::OpenRouter, true], [ProviderType::Anthropic, false]]);
