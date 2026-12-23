<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Conversation\ConversationStore;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\PlanService;
use MinePilot\Plans\ResolvedContent;
use MinePilot\Sources\Dto\ContentVersion;
use MinePilot\Tests\Feature\Plans\PlansFixture as F;

function exclusionsOf(F $f): array
{
    return app(ConversationStore::class)->get($f->user->id, $f->server->id)->exclusions;
}

test('test_plan_exclusions_end_up_in_the_conversation_state_without_duplicates', function () {
    $f = F::make();
    $f->gateway->put('plugins/x/config.yml', "a: 1\n");
    $f->state();
    $proposal = F::proposal([F::step('file_write', ['path' => 'plugins/x/config.yml', 'content' => "a: 2\n"])]);
    $proposal['exclusions'] = ['world', 'plugins/keep', 'world'];

    app(PlanService::class)->createFromProposal($f->user, $f->server, $proposal, $f->ref());
    app(PlanService::class)->createFromProposal($f->user, $f->server, $proposal, $f->ref());

    expect(exclusionsOf($f))->toBe(['world', 'plugins/keep']);
});

test('test_a_plan_whose_exclusions_do_not_fit_is_refused', function () {
    config(['minepilot.conversation_max_exclusions' => 2]);
    $f = F::make();
    $f->gateway->put('a.yml', "a: 1\n");
    $f->state();
    $proposal = F::proposal([F::step('file_write', ['path' => 'a.yml', 'content' => "a: 2\n"])]);
    $proposal['exclusions'] = ['one', 'two', 'three'];

    expect(fn () => app(PlanService::class)->createFromProposal($f->user, $f->server, $proposal, $f->ref()))->toThrow(InvalidPlan::class)
        ->and(exclusionsOf($f))->toBe([]);
});

test('test_a_plan_touching_an_excluded_path_is_refused_and_nothing_is_saved', function () {
    $f = F::make();
    $f->gateway->put('world/level.dat', 'x');
    $f->state();
    $service = app(PlanService::class);
    $service->setExclusions($f->user, $f->server, $f->ref(), ['world*']);
    $proposal = F::proposal([F::step('file_write', ['path' => 'world/level.dat', 'content' => 'y'])]);

    expect(fn () => $service->createFromProposal($f->user, $f->server, $proposal, $f->ref()))->toThrow(InvalidPlan::class);

    expect(app(ConversationStore::class)->get($f->user->id, $f->server->id)->plans)->toBe([]);
});

test('test_a_plan_may_not_touch_what_its_own_exclusions_exclude', function () {
    $f = F::make();
    $f->gateway->put('plugins/x/config.yml', "a: 1\n");
    $f->state();
    $proposal = F::proposal([F::step('file_write', ['path' => 'plugins/x/config.yml', 'content' => "a: 2\n"])]);
    $proposal['exclusions'] = ['plugins/x'];

    expect(fn () => app(PlanService::class)->createFromProposal($f->user, $f->server, $proposal, $f->ref()))
        ->toThrow(InvalidPlan::class);
});

test('test_set_exclusions_replaces_the_list_and_ignores_a_stale_reference', function () {
    $f = F::make();
    $f->state();
    $ref = $f->ref();
    $service = app(PlanService::class);

    $count = $service->setExclusions($f->user, $f->server, $ref, ['a', 'a', 'b']);
    app(ConversationStore::class)->update($f->user->id, $f->server->id, fn ($s) => $s->runId = 'newer-run');

    expect($count)->toBe(2)->and(exclusionsOf($f))->toBe(['a', 'b'])
        ->and($service->setExclusions($f->user, $f->server, $ref, ['c']))->toBe(0)
        ->and(exclusionsOf($f))->toBe(['a', 'b']);
});

function proposeStep(F $f, string $type, array $params, array $exclusions): mixed
{
    $f->state();
    $proposal = F::proposal([F::step($type, $params)]);
    $proposal['exclusions'] = $exclusions;

    return app(PlanService::class)->createFromProposal($f->user, $f->server, $proposal, $f->ref());
}

test('test_a_folder_holding_something_excluded_cannot_be_deleted_moved_or_extracted_into', function (string $type, array $params, array $exclusions) {
    $f = F::make();
    $f->gateway->put('plugins/Essentials/config.yml', 'x')->put('plugins/pack.zip', 'zip');

    expect(fn () => proposeStep($f, $type, $params, $exclusions))->toThrow(InvalidPlan::class);
})->with([
    ['file_delete', ['paths' => ['plugins']], ['plugins/Essentials']],
    ['file_rename', ['from' => 'plugins', 'to' => 'old'], ['plugins/Essentials']],
    ['file_delete', ['paths' => ['plugins/Essentials']], ['*.yml']],
    ['archive_extract', ['path' => 'plugins/pack.zip'], ['plugins/*/config.yml']],
]);

test('test_a_plain_file_can_still_be_deleted_beside_glob_exclusions', function () {
    $f = F::make();
    $f->gateway->put('plugins/Old.jar', 'jar');

    $plan = proposeStep($f, 'file_delete', ['paths' => ['plugins/Old.jar']], ['*.yml', 'plugins/*/config.yml']);

    expect($plan->steps)->not->toBe([]);
});

test('test_content_install_into_an_excluded_folder_is_refused', function () {
    $f = F::make();
    $version = new ContentVersion('v1', 'WorldEdit', 'WorldEdit.jar', 'https://cdn.example/we.jar', null, null, ['1.21'], ['paper'], 'EngineHub', 'modrinth', true);
    $f->resolver->result = new ResolvedContent($version, 'plugins', true, []);

    expect(fn () => proposeStep($f, 'content_install', ['source' => 'modrinth', 'project_id' => 'p', 'version_id' => 'v1'], ['plugins']))
        ->toThrow(fn (InvalidPlan $e) => expect($e->userMessage())->toContain(__('minepilot::exclusions.excluded', ['path' => 'plugins/WorldEdit.jar'])));
});
