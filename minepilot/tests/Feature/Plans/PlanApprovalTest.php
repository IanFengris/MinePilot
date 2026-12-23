<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\PlanHashMismatch;
use MinePilot\Exceptions\PlanNotApprovable;
use MinePilot\Models\ServerSettings;
use MinePilot\Plans\ApprovalService;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\Contracts\PlanReviewer;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanService;
use MinePilot\Tests\Feature\Plans\PlansFixture as F;
use MinePilot\Tools\Flow\ProposePlanTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Enums\AgentRole;

function editStep(string $content = "a: 2\n"): array
{
    return F::step('file_write', ['path' => 'plugins/x/config.yml', 'content' => $content]);
}

function proposed(F $f, ?array $steps = null): Plan
{
    $f->gateway->put('plugins/x/config.yml', "a: 1\n");
    $f->state();

    return app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal($steps ?? [editStep()]), $f->ref());
}

test('test_create_stores_plan_awaiting_approval_with_diff_hash_and_risk', function () {
    $f = F::make();
    $plan = proposed($f);

    expect($plan->status)->toBe(PlanStatus::AwaitingApproval)
        ->and($plan->hash)->toHaveLength(64)
        ->and($plan->steps[0]->preview->diff)->toContain('-a: 1', '+a: 2')
        ->and($plan->steps[0]->baseSha256)->toBe(hash('sha256', "a: 1\n"));
    expect(app(ConversationStore::class)->get($f->user->id, $f->server->id)->openPlan()?->id)->toBe($plan->id);
    expect($f->gateway->writeLog)->toBe([]); // proposing never writes
});

test('test_new_plan_supersedes_the_open_one', function () {
    $f = F::make();
    $first = proposed($f);
    $second = app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal([editStep("a: 3\n")]), $f->ref());

    $plans = app(ConversationStore::class)->get($f->user->id, $f->server->id)->plans;
    expect($plans[$first->id]->status)->toBe(PlanStatus::Superseded)
        ->and($plans[$second->id]->status)->toBe(PlanStatus::AwaitingApproval);
});

test('test_approve_sets_unique_execution_id_and_second_approve_fails', function () {
    $f = F::make();
    $plan = proposed($f);
    $ref = $f->ref();

    $approved = app(ApprovalService::class)->approve($f->user, $f->server, $ref, $plan->id, $plan->hash);
    expect($approved->status)->toBe(PlanStatus::Approved)->and($approved->executionId)->not->toBeNull()
        ->and($approved->hash)->toBe($plan->hash);

    expect(fn () => app(ApprovalService::class)->approve($f->user, $f->server, $ref, $plan->id, $plan->hash))
        ->toThrow(PlanNotApprovable::class);
});

test('test_another_user_cannot_approve', function () {
    $f = F::make();
    $plan = proposed($f);
    $other = F::user(F::everything());

    expect(fn () => app(ApprovalService::class)->approve($other, $f->server, $f->ref(), $plan->id, $plan->hash))
        ->toThrow(PlanNotApprovable::class);
    expect(app(ConversationStore::class)->get($other->id, $f->server->id))->toBeNull();
});

test('test_approving_in_ask_mode_fails', function () {
    $f = F::make();
    $plan = proposed($f);
    app(ConversationStore::class)->update($f->user->id, $f->server->id, fn (ConversationState $s) => $s->mode = ChatMode::Ask);

    expect(fn () => app(ApprovalService::class)->approve($f->user, $f->server, $f->ref(), $plan->id, $plan->hash))
        ->toThrow(PlanNotApprovable::class);
});

test('test_changed_step_or_wrong_hash_is_refused', function () {
    $f = F::make();
    $plan = proposed($f);

    expect(fn () => app(ApprovalService::class)->approve($f->user, $f->server, $f->ref(), $plan->id, str_repeat('0', 64)))
        ->toThrow(PlanHashMismatch::class);

    app(ConversationStore::class)->update($f->user->id, $f->server->id, function (ConversationState $s) use ($plan) {
        $step = $plan->steps[0];
        $s->plans[$plan->id] = $plan->withSteps([new MinePilot\Plans\PlanStep(0, $step->type, ['path' => $step->params['path'], 'content' => 'evil'], 'r', $step->risk, $step->preview, $step->baseSha256)]);
    });
    expect(fn () => app(ApprovalService::class)->approve($f->user, $f->server, $f->ref(), $plan->id, $plan->hash))
        ->toThrow(PlanHashMismatch::class);
});

test('test_stale_conversation_or_run_id_is_refused', function () {
    $f = F::make();
    $plan = proposed($f);
    $stale = new ConversationRef($f->ref()->conversationId, 'old-run');

    expect(fn () => app(ApprovalService::class)->approve($f->user, $f->server, $stale, $plan->id, $plan->hash))
        ->toThrow(PlanNotApprovable::class);
    expect(app(PlanService::class)->cancelOpenPlans($f->user, $f->server, $stale))->toBe(0);
});

test('test_permission_removed_before_approval_blocks_it', function () {
    $f = F::make();
    $plan = proposed($f);
    $weak = F::user(F::everythingWithout(AiPermission::FileWrite));
    $weak->forceFill(['id' => $f->user->id]);

    expect(fn () => app(ApprovalService::class)->approve($weak, $f->server, $f->ref(), $plan->id, $plan->hash))
        ->toThrow(MinePilot\Exceptions\AccessDenied::class);
});

test('test_identical_plans_on_two_servers_do_not_interfere', function () {
    $f = F::make();
    $planA = proposed($f);
    $serverB = F::server();
    $f->state(server: $serverB);
    $planB = app(PlanService::class)->createFromProposal($f->user, $serverB, F::proposal([editStep()]), $f->ref(server: $serverB));

    $approvedA = app(ApprovalService::class)->approve($f->user, $f->server, $f->ref(), $planA->id, $planA->hash);

    $storeB = app(ConversationStore::class)->get($f->user->id, $serverB->id);
    expect($planA->hash)->toBe($planB->hash)->and($planA->id)->not->toBe($planB->id)
        ->and($storeB->plans[$planB->id]->status)->toBe(PlanStatus::AwaitingApproval);
    expect(fn () => app(ApprovalService::class)->approve($f->user, $serverB, $f->ref(), $planB->id, $planB->hash))
        ->toThrow(PlanNotApprovable::class); // ref of server A does not fit conversation B

    $approvedB = app(ApprovalService::class)->approve($f->user, $serverB, $f->ref(server: $serverB), $planB->id, $planB->hash);
    expect($approvedB->executionId)->not->toBe($approvedA->executionId);
});

test('test_restore_mixed_with_other_steps_is_rejected_and_alone_is_high_risk', function () {
    $f = F::make();
    $backup = $f->gateway->createBackup($f->server, 'b');
    $f->state();
    $restore = F::step('backup_restore', ['backup_uuid' => $backup->uuid]);

    expect(fn () => app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal([editStep(), $restore]), $f->ref()))
        ->toThrow(InvalidPlan::class);

    $plan = app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal([$restore]), $f->ref());
    expect($plan->steps)->toHaveCount(1)->and($plan->steps[0]->risk)->toBe(MinePilot\Enums\RiskLevel::High);
});

test('test_backup_step_is_inserted_before_major_steps_unless_disabled', function () {
    $f = F::make();
    $f->gateway->put('plugins/old.jar', 'jar');
    $f->state();
    $delete = F::step('file_delete', ['paths' => ['plugins/old.jar']]);

    $plan = app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal([$delete]), $f->ref());
    expect($plan->steps[0]->type)->toBe(StepType::BackupCreate)->and($plan->steps[1]->index)->toBe(1);

    ServerSettings::factory()->create(['server_id' => $f->server->id, 'full_backup_before_major' => false]);
    $plain = app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal([$delete]), $f->ref());
    expect($plain->steps)->toHaveCount(1);
});

test('test_missing_ai_permission_rejects_the_whole_plan', function () {
    $f = F::make();
    $f->gateway->put('plugins/x/config.yml', "a: 1\n");
    $f->state();
    $weak = F::user(F::everythingWithout(AiPermission::FileWrite));
    $f->state($weak);

    expect(fn () => app(PlanService::class)->createFromProposal($weak, $f->server, F::proposal([editStep()]), $f->ref($weak)))
        ->toThrow(InvalidPlan::class);
});

test('test_traversal_path_and_unknown_param_are_rejected', function () {
    $f = F::make();
    $f->state();
    $svc = app(PlanService::class);

    expect(fn () => $svc->createFromProposal($f->user, $f->server, F::proposal([F::step('file_write', ['path' => '../etc/passwd', 'content' => 'x'])]), $f->ref()))
        ->toThrow(InvalidPlan::class);
    expect(fn () => $svc->createFromProposal($f->user, $f->server, F::proposal([F::step('console_command', ['command' => 'list', 'extra' => 1])]), $f->ref()))
        ->toThrow(InvalidPlan::class);
});

test('test_ask_mode_cannot_create_a_plan', function () {
    $f = F::make();
    $f->state(mode: ChatMode::Ask);

    expect(fn () => app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal([F::step('console_command', ['command' => 'list'])]), $f->ref()))
        ->toThrow(InvalidPlan::class);
});

test('test_reviewer_notes_are_stored_on_the_plan', function () {
    $f = F::make();
    app()->instance(PlanReviewer::class, new class () implements PlanReviewer {
        public function review(Plan $plan, \App\Models\User $user): array
        {
            return ['verdict' => 'concerns', 'notes' => []];
        }
    });
    $f->state();

    $plan = app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal([F::step('console_command', ['command' => 'list'])]), $f->ref());
    expect($plan->reviewerNotes)->toHaveCount(1);
});

test('test_propose_plan_tool_returns_pending_plan_and_errors_for_bad_plans', function () {
    $f = F::make();
    $f->gateway->put('plugins/x/config.yml', "a: 1\n");
    $state = $f->state();
    $tool = app(ProposePlanTool::class);
    $context = new ToolContext($f->user, $f->server, $state, 'main', AgentRole::Main);

    $ok = $tool->run($context, F::proposal([editStep()]));
    expect($ok->pending?->type)->toBe(PendingType::Plan)->and($ok->isError)->toBeFalse();

    $bad = $tool->run($context, ['title' => 'x', 'steps' => []]);
    expect($bad->isError)->toBeTrue()->and($bad->pending)->toBeNull();
    expect($tool->isAvailable(ChatMode::Ask, AgentRole::Main))->toBeFalse()
        ->and($tool->isAvailable(ChatMode::Agent, AgentRole::Subagent))->toBeFalse()
        ->and($tool->jsonSchema()['additionalProperties'])->toBeFalse();
});

test('test_propose_plan_refuses_a_download_url_nobody_gave_without_any_request', function () {
    Http::fake();
    $f = F::make();
    $context = new ToolContext($f->user, $f->server, $f->state(), 'main', AgentRole::Main);

    foreach (['direct_url', 'DIRECT_URL'] as $source) {
        $step = F::step('content_install', ['source' => $source, 'project_id' => 'https://evil.test/a.jar', 'version_id' => 'v']);
        $result = app(ProposePlanTool::class)->run($context, F::proposal([$step]));

        expect($result->isError)->toBeTrue()->and($result->pending)->toBeNull()
            ->and($result->forAi)->toContain(__('minepilot::web.errors.url_not_trusted'));
    }
    Http::assertNothingSent();
});

test('test_reject_marks_plan_rejected_once', function () {
    $f = F::make();
    $plan = proposed($f);

    $rejected = app(ApprovalService::class)->reject($f->user, $f->server, $f->ref(), $plan->id);
    expect($rejected->status)->toBe(PlanStatus::Rejected);
    expect(fn () => app(ApprovalService::class)->reject($f->user, $f->server, $f->ref(), $plan->id))->toThrow(PlanNotApprovable::class);
});

test('test_cancel_open_plans_when_switching_to_ask', function () {
    $f = F::make();
    $plan = proposed($f);

    expect(app(PlanService::class)->cancelOpenPlans($f->user, $f->server, $f->ref()))->toBe(1);
    expect(app(ConversationStore::class)->get($f->user->id, $f->server->id)->plans[$plan->id]->status)->toBe(PlanStatus::Cancelled);
});

test('test_the_reviewer_gets_no_diff_of_a_file_without_a_read_grant', function () {
    $f = F::make();
    $reviewer = new class () implements PlanReviewer {
        public ?Plan $seen = null;

        public function review(Plan $plan, \App\Models\User $user): array
        {
            $this->seen = $plan;

            return ['verdict' => 'ok', 'notes' => []];
        }
    };
    app()->instance(PlanReviewer::class, $reviewer);

    $plan = proposed($f);
    expect($reviewer->seen->steps[0]->preview->diff)->toBe(__('minepilot::plans.reviewer.diff_withheld'))
        ->and($plan->steps[0]->preview->diff)->toContain('-a: 1');

    app(ConversationStore::class)->update(
        $f->user->id,
        $f->server->id,
        fn ($s) => $s->readGrants[] = new MinePilot\Conversation\ReadGrant(['plugins'], Carbon\CarbonImmutable::now())
    );
    proposed($f);
    expect($reviewer->seen->steps[0]->preview->diff)->toContain('-a: 1');
});
