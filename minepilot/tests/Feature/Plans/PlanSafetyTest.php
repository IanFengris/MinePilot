<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Access\PermissionMap;
use MinePilot\Backups\BackupPolicy;
use MinePilot\Backups\BackupService;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\FileChangedSinceProposal;
use MinePilot\Models\ChangeRecord;
use MinePilot\Plans\DiffRenderer;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\Execution\StepPreflight;
use MinePilot\Plans\PlanService;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\ResolvedContent;
use MinePilot\Plans\StepHandlerRegistry;
use MinePilot\Sources\Dto\ContentVersion;
use MinePilot\Tests\Feature\Plans\PlansFixture as F;

test('test_same_path_in_two_steps_is_rejected', function () {
    $f = F::make();
    $f->gateway->put('plugins/x/config.yml', "a: 1\n");
    $f->state();
    $steps = [
        F::step('file_write', ['path' => 'plugins/x/config.yml', 'content' => "a: 2\n"]),
        F::step('file_write', ['path' => './plugins//x/config.yml', 'content' => "a: 3\n"]),
    ];

    expect(fn () => app(PlanService::class)->createFromProposal($f->user, $f->server, F::proposal($steps), $f->ref()))
        ->toThrow(InvalidPlan::class);
});

test('test_execute_time_preflight_checks_the_native_archive_permission', function () {
    $f = F::make();
    $f->gateway->put('plugins/pack.zip', 'zip');
    $weak = F::user(array_values(array_diff(F::everything(), (new PermissionMap())->nativeForExtract())));
    $handler = app(StepHandlerRegistry::class)->get(StepType::ArchiveExtract);
    $step = new PlanStep(0, StepType::ArchiveExtract, ['path' => 'plugins/pack.zip'], 'r');

    expect(fn () => app(StepPreflight::class)->check($weak, $f->server, $step, $handler))->toThrow(AccessDenied::class);
});

test('test_recheck_after_the_backup_refuses_a_file_edited_meanwhile', function () {
    $f = F::make();
    $f->gateway->put('a.txt', 'old');
    $handler = app(StepHandlerRegistry::class)->get(StepType::FileWrite);
    $step = new PlanStep(0, StepType::FileWrite, ['path' => 'a.txt', 'content' => 'new'], 'r', RiskLevel::Low, null, hash('sha256', 'old'));
    $preflight = app(StepPreflight::class);

    $preflight->recheck($f->server, $step, $handler); // unchanged: fine
    $f->gateway->put('a.txt', 'edited during the backup');

    expect(fn () => $preflight->recheck($f->server, $step, $handler))->toThrow(FileChangedSinceProposal::class);
});

test('test_rename_of_a_folder_takes_a_full_backup_instead_of_failing', function () {
    $f = F::make();
    $f->gateway->put('plugins/Foo/a.yml', 'x');
    $handler = app(StepHandlerRegistry::class)->get(StepType::FileRename);
    $step = new PlanStep(0, StepType::FileRename, ['from' => 'plugins/Foo', 'to' => 'plugins/Bar'], 'r');
    $record = ChangeRecord::factory()->create(['server_id' => $f->server->id]);

    $plan = app(BackupPolicy::class)->planFor($step, $handler, $record->execution_id ?? 'exec-1');
    $uuid = app(BackupService::class)->protect($f->server, $record, $plan);

    expect($uuid)->not->toBeNull()->and($f->gateway->backups)->toHaveCount(1);
});

test('test_backup_restore_gets_no_extra_full_backup', function () {
    $f = F::make();
    $handler = app(StepHandlerRegistry::class)->get(StepType::BackupRestore);
    $step = new PlanStep(0, StepType::BackupRestore, ['backup_uuid' => '00000000-0000-4000-8000-000000000001'], 'r');

    $plan = app(BackupPolicy::class)->planFor($step, $handler, 'exec-2');

    expect($plan->full)->toBeFalse();
});

test('test_content_install_refuses_an_existing_file_and_deletes_a_download_with_a_wrong_hash', function () {
    $f = F::make();
    $handler = app(StepHandlerRegistry::class)->get(StepType::ContentInstall);
    $params = ['source' => 'modrinth', 'project_id' => 'p', 'version_id' => 'v1'];
    $version = new ContentVersion('v1', 'WE', 'WE.jar', 'https://cdn.example/we.jar', sha1('something else'), null, ['1.21'], ['paper'], 'a', 'modrinth', true);
    $f->resolver->result = new ResolvedContent($version, 'plugins', true, []);
    $step = new PlanStep(0, StepType::ContentInstall, $params, 'r');
    $step = $step->withPreview($handler->preview($step, $f->server));

    // 1. wrong hash: the pulled file is removed again
    expect(fn () => $handler->execute($step, $f->server, $f->user))->toThrow(InvalidPlan::class);
    expect($f->gateway->files)->not->toHaveKey('plugins/WE.jar');

    // 2. destination appeared after approval: nothing is pulled over it
    $f->gateway->put('plugins/WE.jar', 'existing');
    $f->gateway->pulls = [];
    expect(fn () => $handler->execute($step, $f->server, $f->user))->toThrow(InvalidPlan::class);
    expect($f->gateway->pulls)->toBe([])->and($f->gateway->files['plugins/WE.jar'])->toBe('existing');
});

test('test_a_diff_over_the_cap_is_refused_instead_of_cut', function () {
    config(['minepilot.plan_diff_max_chars' => 61]);

    expect(fn () => app(DiffRenderer::class)->unified('a.txt', "x\n", str_repeat('ä', 80)."\n"))
        ->toThrow(InvalidPlan::class);
});

test('test_diff_does_not_split_characters_that_contain_byte_0x85', function () {
    $diff = app(DiffRenderer::class)->unified('a.txt', "x\n", "ok ✅ Å done\n");

    expect($diff)->toContain('+ok ✅ Å done'."\n");
});

test('test_diff_of_a_latin1_file_is_valid_utf8', function () {
    $diff = app(DiffRenderer::class)->unified('a.txt', "caf\xE9\n", "tea\n");

    expect(mb_check_encoding($diff, 'UTF-8'))->toBeTrue();
});

test('test_changed_lines_that_look_like_diff_headers_are_counted', function () {
    $renderer = app(DiffRenderer::class);

    expect($renderer->counts($renderer->unified('a.yml', "a: 1\n---\nb: 2\n", "a: 1\nb: 2\n++ c\n")))
        ->toBe(['added' => 1, 'removed' => 1]);
});
