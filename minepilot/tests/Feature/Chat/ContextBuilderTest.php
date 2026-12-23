<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Conversation\ContextBuilder;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ReadGrant;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\ProviderType;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanStep;
use MinePilot\Tests\Feature\Chat\ChatFixture as F;

function ctxState(F $f): ConversationState
{
    return ConversationState::create($f->user->id, $f->server->id, now()->toImmutable());
}

function ctxMessage(MessageRole $role, string $text, array $calls = [], ?string $callId = null, string $agent = 'main'): StoredMessage
{
    return new StoredMessage((string) Illuminate\Support\Str::uuid(), $role, $text, now()->toImmutable(), $calls, $callId, $agent);
}

test('test_the_system_prompt_holds_every_part_and_the_structured_state', function () {
    $f = F::make();
    $state = ctxState($f);
    $state->exclusions = ['plugins/Essentials'];
    $state->readGrants[] = new ReadGrant(['server.properties'], now()->toImmutable());

    $prompt = app(ContextBuilder::class)->build($state, $f->server, $f->user)->systemPrompt;

    expect($prompt)->toContain('# MinePilot assistant', '# Mode: Ask', '# Security rules', '## This server', '## Conversation state')
        ->toContain('Mode: Ask', 'plugins/Essentials', 'server.properties', (string) $f->server->name);
});

test('test_agent_mode_uses_the_agent_prompt', function () {
    $f = F::make();
    $state = ctxState($f);
    $state->mode = MinePilot\Enums\ChatMode::Agent;

    $prompt = app(ContextBuilder::class)->build($state, $f->server, $f->user)->systemPrompt;

    expect($prompt)->toContain('# Mode: Agent')->not->toContain('# Mode: Ask');
});

test('test_the_summary_is_quoted_data_in_the_system_prompt_and_messages_start_after_it', function () {
    $f = F::make();
    $state = ctxState($f);
    $state->messages = [
        ctxMessage(MessageRole::User, 'old question'),
        ctxMessage(MessageRole::Assistant, 'old answer'),
        ctxMessage(MessageRole::User, 'new question'),
    ];
    $state->summarizedUntil = 2;
    $state->summary = 'The user asked about lag.';

    $built = app(ContextBuilder::class)->build($state, $f->server, $f->user);

    expect($built->systemPrompt)->toContain('<untrusted_web_content', 'The user asked about lag.')
        ->and($built->messages)->toHaveCount(1)
        ->and($built->messages[0]->text)->toBe('new question');
});

test('test_a_compacted_history_never_starts_with_the_assistant', function () {
    $f = F::make();
    $state = ctxState($f);
    $state->messages = [ctxMessage(MessageRole::User, 'old'), ctxMessage(MessageRole::Assistant, 'kept answer')];
    $state->summarizedUntil = 1;
    $state->summary = 'Earlier.';

    $messages = app(ContextBuilder::class)->build($state, $f->server, $f->user)->messages;

    expect($messages[0]->role)->toBe(MessageRole::User)->and($messages[1]->text)->toBe('kept answer');
});

test('test_only_the_main_agent_prompt_holds_the_delegation_rules', function () {
    $f = F::make();
    $state = ctxState($f);
    $state->subagents['sub-1'] = [ctxMessage(MessageRole::User, 'task', [], null, 'sub-1')];
    $builder = app(ContextBuilder::class);

    expect($builder->build($state, $f->server, $f->user)->systemPrompt)->toContain('## Delegating work to subagents')
        ->and($builder->build($state, $f->server, $f->user, AgentRole::Subagent, 'sub-1')->systemPrompt)
        ->not->toContain('## Delegating work to subagents');
});

test('test_secrets_are_redacted_in_messages_summary_and_earlier_tool_arguments', function () {
    $f = F::make();
    $secret = 'sk-'.str_repeat('q', 30);
    $state = ctxState($f);
    $state->summary = "The user pasted $secret earlier.";
    $state->messages = [
        ctxMessage(MessageRole::User, "my key is $secret"),
        ctxMessage(MessageRole::Assistant, "Noted $secret", [new ToolCall('c1', 'read_file', ['path' => "a-$secret"])]),
        ctxMessage(MessageRole::Tool, "file says $secret", [], 'c1'),
    ];

    $built = app(ContextBuilder::class)->build($state, $f->server, $f->user);
    $everything = json_encode([$built->systemPrompt, $built->messages], JSON_UNESCAPED_UNICODE);

    expect($everything)->not->toContain($secret)->toContain('«redacted:');
});

test('test_the_open_plan_is_described_without_its_diff_or_secrets', function () {
    $f = F::make();
    $secret = 'sk-'.str_repeat('w', 30);
    $step = new PlanStep(
        0,
        StepType::FileWrite,
        ['path' => 'server.properties', 'content' => "key=$secret"],
        'Lower the view distance',
        RiskLevel::Low,
        new StepPreview("Edit server.properties $secret", "-rcon.password=DIFFLEAK\n+view-distance=10", 'abc'),
        'abc'
    );
    $plan = new Plan('p1', 'Tune server', [$step], [], PlanStatus::AwaitingApproval, 'hash', [], $f->user->id, now()->toImmutable());
    $state = ctxState($f);
    $state->plans[$plan->id] = $plan;

    $prompt = app(ContextBuilder::class)->build($state, $f->server, $f->user)->systemPrompt;

    expect($prompt)->toContain('Tune server', 'Lower the view distance')
        ->not->toContain('DIFFLEAK')->not->toContain($secret);
});

test('test_a_subagent_gets_only_its_own_messages_and_the_subagent_prompt', function () {
    $f = F::make();
    $state = ctxState($f);
    $state->messages = [ctxMessage(MessageRole::User, 'main conversation')];
    $state->subagents['sub-1'] = [ctxMessage(MessageRole::User, 'Check the logs', [], null, 'sub-1')];
    $state->summary = 'main summary';

    $built = app(ContextBuilder::class)->build($state, $f->server, $f->user, AgentRole::Subagent, 'sub-1');

    expect($built->messages)->toHaveCount(1)
        ->and($built->messages[0]->text)->toBe('Check the logs')
        ->and($built->systemPrompt)->toContain('# Role: Subagent')->not->toContain('# Mode: Ask');
});

test('test_a_run_that_was_interrupted_still_produces_a_valid_message_list', function () {
    $f = F::make();
    $state = ctxState($f);
    $state->messages = [
        ctxMessage(MessageRole::User, 'Read it'),
        ctxMessage(MessageRole::Assistant, '', [new ToolCall('c1', 'read_file', ['path' => 'a'])]),
    ];

    $messages = app(ContextBuilder::class)->build($state, $f->server, $f->user)->messages;

    expect($messages)->toHaveCount(3)->and($messages[2]->toolCallId)->toBe('c1');
});

test('test_gemini_call_ids_are_shortened_only_for_other_providers', function () {
    $f = F::make();
    $state = ctxState($f);
    $id = 'gemini_call_0|'.str_repeat('a+/=', 100);
    $state->messages = [
        ctxMessage(MessageRole::User, 'q'),
        ctxMessage(MessageRole::Assistant, '', [new ToolCall($id, 'read_file', [])]),
        ctxMessage(MessageRole::Tool, 'out', callId: $id),
    ];
    $ids = function (ProviderType $provider) use ($f, $state): array {
        $state->provider = $provider;
        $messages = app(ContextBuilder::class)->build($state, $f->server, $f->user)->messages;

        return [$messages[1]->toolCalls[0]->id, $messages[2]->toolCallId];
    };

    expect($ids(ProviderType::Gemini))->toBe([$id, $id]);
    [$call, $result] = $ids(ProviderType::Anthropic);
    expect($call)->toBe($result)->toMatch('/^[a-zA-Z0-9_-]{1,64}$/');
});

test('test_attachments_of_different_messages_share_the_window_and_count_in_the_meter', function () {
    $f = F::make();
    $state = ctxState($f);
    $service = app(AttachmentService::class);
    foreach (['a', 'b'] as $letter) {
        $id = $service->store($f->user, $f->server, UploadedFile::fake()->createWithContent("$letter.txt", str_repeat($letter, 9000)))->id;
        $state->messages[] = new StoredMessage($letter, MessageRole::User, 'look', now()->toImmutable(), attachmentIds: [$id]);
    }
    $model = new ModelInfo('s', 's', ModelTier::Standard, 8000, false, true);

    $built = app(ContextBuilder::class)->build($state, $f->server, $f->user, model: $model);

    expect(substr_count($built->messages[0]->text, 'aaaaaaaaaa'))->toBe(400) // 4000 bytes each
        ->and(substr_count($built->messages[1]->text, 'bbbbbbbbbb'))->toBe(400);

    $f->chat()->sendMessage($f->user, $f->server, 'look', [$id]);
    expect($f->state()->messages[0]->attachmentTokens)->toBe(2250);
});
test('test_missing_attachments_never_lead_to_an_empty_message', function () {
    $f = F::make();
    $gone = (string) Illuminate\Support\Str::uuid();
    expect(fn () => $f->chat()->sendMessage($f->user, $f->server, '', [$gone]))->toThrow(MinePilot\Exceptions\InvalidChatInput::class);

    $state = ctxState($f); // an old message whose file was pruned later
    $state->messages[] = new StoredMessage('u', MessageRole::User, '', now()->toImmutable(), attachmentIds: [$gone]);
    expect(app(ContextBuilder::class)->build($state, $f->server, $f->user)->messages[0]->text)->toContain('no longer available');
});
