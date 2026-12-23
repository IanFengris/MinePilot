<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanHasher;
use MinePilot\Plans\PlanStep;

function hashPlan(array $params = ['path' => 'a.yml', 'content' => 'x'], ?string $base = 'abc', array $exclusions = []): Plan
{
    return new Plan(
        'p',
        'Title',
        [new PlanStep(0, StepType::FileWrite, $params, 'r', baseSha256: $base)],
        $exclusions,
        PlanStatus::AwaitingApproval,
        '',
        [],
        1,
        CarbonImmutable::now()
    );
}

test('test_hash_is_stable_and_ignores_key_order_title_status_and_execution_id', function () {
    $h = new PlanHasher();
    $a = hashPlan(['path' => 'a.yml', 'content' => 'x']);
    $b = hashPlan(['content' => 'x', 'path' => 'a.yml'])->withStatus(PlanStatus::Approved)->withExecutionId('e');

    expect($h->hash($a))->toBe($h->hash($b))->and($h->hash($a))->toHaveLength(64);
});

test('test_hash_changes_when_params_base_hash_or_exclusions_change', function () {
    $h = new PlanHasher();
    $base = $h->hash(hashPlan());

    expect($h->hash(hashPlan(['path' => 'a.yml', 'content' => 'y'])))->not->toBe($base)
        ->and($h->hash(hashPlan(base: 'def')))->not->toBe($base)
        ->and($h->hash(hashPlan(exclusions: ['no restart'])))->not->toBe($base);
});

test('test_hash_changes_when_step_order_or_type_changes', function () {
    $h = new PlanHasher();
    $s1 = new PlanStep(0, StepType::FileWrite, ['path' => 'a'], 'r');
    $s2 = new PlanStep(1, StepType::Power, ['action' => 'restart'], 'r');
    $make = fn (array $steps) => new Plan('p', 't', $steps, [], PlanStatus::AwaitingApproval, '', [], 1, CarbonImmutable::now());

    expect($h->hash($make([$s1, $s2])))->not->toBe($h->hash($make([$s2->withIndex(0), $s1->withIndex(1)])))
        ->and($h->hash($make([$s1])))->not->toBe($h->hash($make([new PlanStep(0, StepType::FileCreate, ['path' => 'a'], 'r')])));
});
