<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Plans\Execution\ExecutionReporter;
use MinePilot\Tests\Feature\Executor\ExecutorFixture as Fx;

test('test_failed_job_marks_the_plan_failed_and_clears_the_run_status', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'a.txt', 'B', 'A')]);
    $fx->store->update($fx->user->id, $fx->server->id, function ($s): void {
        $s->plans['plan-1'] = $s->plans['plan-1']->withStatus(PlanStatus::Executing);
    });

    $fx->job()->failed(new RuntimeException('worker died'));

    expect($fx->planStatus())->toBe(PlanStatus::Failed)
        ->and($fx->state()->runStatus)->toBe(RunStatus::Running) // the agent was woken
        ->and($fx->state()->activity)->not->toBe([])
        ->and($fx->lastMessage())->toBe(__('minepilot::history.errors.unexpected'));
});

test('test_failed_job_does_not_touch_a_plan_that_already_finished', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'a.txt', 'B', 'A')]);
    $fx->gateway->put('a.txt', 'A');
    $fx->run();

    $fx->job()->failed(new RuntimeException('late'));

    expect($fx->planStatus())->toBe(PlanStatus::Completed);
});

test('test_late_reporter_write_does_not_recreate_a_deleted_conversation', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'a.txt', 'B', 'A')]);
    $fx->store->delete($fx->user->id, $fx->server->id);

    app(ExecutionReporter::class)->step($fx->request, Fx::writeStep(0, 'a.txt', 'B', 'A'), ActivityStatus::Completed, CarbonImmutable::now());
    app(ExecutionReporter::class)->abandon($fx->request);

    expect($fx->store->get($fx->user->id, $fx->server->id))->toBeNull();
});

test('test_update_if_exists_never_creates_and_aborts_on_exception', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'a.txt', 'B', 'A')]);

    expect($fx->store->updateIfExists(999, 999, fn () => null))->toBeNull()
        ->and($fx->store->get(999, 999))->toBeNull();

    $before = $fx->state()->version;
    expect(fn () => $fx->store->updateIfExists($fx->user->id, $fx->server->id, function (): void {
        throw new RuntimeException('abort');
    }))->toThrow(RuntimeException::class);
    expect($fx->state()->version)->toBe($before);
});
