<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\BackupKind;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\BackupStepInserter;
use MinePilot\Plans\PlanStep;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Plans\ResolvedContent;
use MinePilot\Plans\StepHandlerRegistry;
use MinePilot\Server\Dto\ServerResources;
use MinePilot\Sources\Dto\ContentVersion;
use MinePilot\Tests\Feature\Plans\PlansFixture as F;

/** Runs validate, preview (copying the base hash onto the step), execute and verify. */
function runStep(F $f, StepType $type, array $params): array
{
    $handler = app(StepHandlerRegistry::class)->get($type);
    $step = new PlanStep(0, $type, $params, 'r');
    $handler->validate($step, $f->server);
    $step = $step->withPreview($handler->preview($step, $f->server));
    $outcome = $handler->execute($step, $f->server, $f->user);

    return [$outcome, $handler->verify($step, $f->server, $outcome), $step, $handler];
}

test('test_every_step_type_has_a_handler_of_that_type', function () {
    $registry = app(StepHandlerRegistry::class);
    foreach (StepType::cases() as $type) {
        expect($registry->get($type)->type())->toBe($type);
    }
});

test('test_file_write_executes_and_verifies_by_sha256', function () {
    $f = F::make();
    $f->gateway->put('server.properties', "view-distance=12\n");

    [$outcome, $ok, $step, $handler] = runStep($f, StepType::FileWrite, ['path' => 'server.properties', 'content' => "view-distance=10\n"]);

    expect($ok)->toBeTrue()->and($outcome->afterSha256)->toBe(hash('sha256', "view-distance=10\n"))
        ->and($f->gateway->files['server.properties'])->toBe("view-distance=10\n")
        ->and($step->baseSha256)->toBe(hash('sha256', "view-distance=12\n"))
        ->and($handler->backupKind($step))->toBe(BackupKind::FileSnapshot);

    $f->gateway->put('server.properties', 'tampered');
    expect($handler->verify($step, $f->server, $outcome))->toBeFalse();
});

test('test_file_write_refuses_missing_file_and_redaction_placeholder', function () {
    $f = F::make();
    $f->gateway->put('a.yml', 'x');
    $h = app(StepHandlerRegistry::class)->get(StepType::FileWrite);

    expect(fn () => $h->validate(new PlanStep(0, StepType::FileWrite, ['path' => 'nope.yml', 'content' => 'x'], 'r'), $f->server))->toThrow(InvalidPlan::class);
    expect(fn () => $h->validate(new PlanStep(0, StepType::FileWrite, ['path' => 'a.yml', 'content' => 'pw: «redacted:password»'], 'r'), $f->server))->toThrow(InvalidPlan::class);
});

test('test_file_create_makes_parent_folders_and_refuses_existing', function () {
    $f = F::make();

    [$outcome, $ok] = runStep($f, StepType::FileCreate, ['path' => 'plugins/New/config.yml', 'content' => "k: v\n"]);

    expect($ok)->toBeTrue()->and($f->gateway->files['plugins/New/config.yml'])->toBe("k: v\n")
        ->and($f->gateway->directories)->toHaveKeys(['plugins', 'plugins/New']);
    expect(fn () => runStep($f, StepType::FileCreate, ['path' => 'plugins/New/config.yml', 'content' => 'z']))->toThrow(InvalidPlan::class);
});

test('test_file_delete_groups_by_folder_and_verifies_absence', function () {
    $f = F::make();
    $f->gateway->put('plugins/a.jar', '1')->put('plugins/b.jar', '2')->put('old.log', '3');

    [, $ok, $step, $handler] = runStep($f, StepType::FileDelete, ['paths' => ['plugins/a.jar', 'plugins/b.jar', 'old.log']]);

    expect($ok)->toBeTrue()->and($f->gateway->files)->toBe([])
        ->and($handler->backupKind($step))->toBe(BackupKind::Full);
});

test('test_file_rename_renames_in_place_and_refuses_moves', function () {
    $f = F::make();
    $f->gateway->put('plugins/A.jar', 'j');

    [, $ok] = runStep($f, StepType::FileRename, ['from' => 'plugins/A.jar', 'to' => 'plugins/A.jar.disabled']);
    expect($ok)->toBeTrue()->and($f->gateway->files)->toHaveKey('plugins/A.jar.disabled')->not->toHaveKey('plugins/A.jar');

    expect(fn () => runStep($f, StepType::FileRename, ['from' => 'plugins/A.jar.disabled', 'to' => 'other/A.jar']))->toThrow(InvalidPlan::class);
});

test('test_archive_extract_decompresses_next_to_the_archive', function () {
    $f = F::make();
    $f->gateway->put('plugins/pack.zip', 'zip');

    [, $ok, $step, $handler] = runStep($f, StepType::ArchiveExtract, ['path' => 'plugins/pack.zip']);

    expect($ok)->toBeTrue()->and($f->gateway->decompressed)->toBe(['plugins/pack.zip'])
        ->and($handler->backupKind($step))->toBe(BackupKind::Full);
    $f->gateway->put('a.txt', 'x');
    expect(fn () => runStep($f, StepType::ArchiveExtract, ['path' => 'a.txt']))->toThrow(InvalidPlan::class);
});

test('test_console_command_is_sent_verbatim_and_leading_slash_is_refused', function () {
    $f = F::make();

    [, $ok] = runStep($f, StepType::ConsoleCommand, ['command' => 'say  hello ']);
    expect($ok)->toBeTrue()->and($f->gateway->commands)->toBe(['say  hello ']);

    $h = app(StepHandlerRegistry::class)->get(StepType::ConsoleCommand);
    foreach (['/say hi', "say a\nstop", '   '] as $bad) {
        expect(fn () => $h->validate(new PlanStep(0, StepType::ConsoleCommand, ['command' => $bad], 'r'), $f->server))->toThrow(InvalidPlan::class);
    }
});

test('test_power_verifies_by_polling_state_and_times_out_as_unverified', function () {
    $f = F::make();
    $f->gateway->resources = new ServerResources('offline');
    $f->sleeper->onSleep = function (int $total) use ($f) {
        if ($total >= 3) {
            $f->gateway->resources = new ServerResources('running');
        }
    };

    [, $ok] = runStep($f, StepType::Power, ['action' => 'start']);
    expect($ok)->toBeTrue()->and($f->gateway->powerActions)->toHaveCount(1)->and($f->sleeper->total)->toBe(3);

    $f->sleeper->onSleep = null;
    $f->sleeper->total = 0;
    $f->gateway->resources = new ServerResources('running');
    [, $stopped] = runStep($f, StepType::Power, ['action' => 'stop']);
    expect($stopped)->toBeFalse()->and($f->sleeper->total)->toBe(180);
});

test('test_restart_counts_only_when_the_old_process_ended', function (array $states, bool $expected) {
    $f = F::make();
    $show = function (int $second) use ($f, $states): void {
        [$state, $uptime] = $states[min($second, count($states) - 1)];
        $f->gateway->resources = new ServerResources($state, uptimeSeconds: $uptime);
    };
    $show(0);
    $f->sleeper->onSleep = $show;

    [, $ok] = runStep($f, StepType::Power, ['action' => 'restart']);

    expect($ok)->toBe($expected);
})->with([
    'never went down' => [[['running', 500], ['running', 501]], false],
    'node missed one poll' => [[['running', 500], ['missing', 0], ['running', 502]], false],
    'slow stop' => [[...array_fill(0, 20, ['running', 500]), ['stopping', 520], ['offline', 0], ['starting', 1], ['running', 9]], true],
    'fast restart seen by uptime' => [[['running', 500], ['running', 1]], true],
]);

test('test_backup_create_waits_and_verifies_backup_exists', function () {
    $f = F::make();

    [$outcome, $ok] = runStep($f, StepType::BackupCreate, ['name' => 'Before change']);
    expect($ok)->toBeTrue()->and($outcome->backupUuid)->not->toBeNull();

    $h = app(StepHandlerRegistry::class)->get(StepType::BackupCreate);
    $delete = new PlanStep(0, StepType::FileDelete, ['paths' => ['a']], 'r');
    foreach (['Удалить старые плагины и обновить конфигурацию сервера', str_repeat('字', 60)] as $title) {
        $h->validate(app(BackupStepInserter::class)->insert([$delete], $f->server, $title)[0], $f->server); // must not throw
    }
    expect(fn () => $h->validate(new PlanStep(0, StepType::BackupCreate, ['name' => '../bad<name>'], 'r'), $f->server))->toThrow(InvalidPlan::class);
});

test('test_backup_restore_uses_actor_and_needs_a_real_backup', function () {
    $f = F::make();
    $backup = $f->gateway->createBackup($f->server, 'nightly');

    [$outcome, $ok] = runStep($f, StepType::BackupRestore, ['backup_uuid' => $backup->uuid]);
    expect($ok)->toBeTrue()->and($f->gateway->restoredBackups)->toBe([$backup->uuid]);

    $h = app(StepHandlerRegistry::class)->get(StepType::BackupRestore);
    $step = new PlanStep(0, StepType::BackupRestore, ['backup_uuid' => $backup->uuid], 'r');
    expect(fn () => $h->execute($step, $f->server))->toThrow(InvalidPlan::class);
    expect(fn () => $h->validate(new PlanStep(0, StepType::BackupRestore, ['backup_uuid' => '11111111-1111-4111-8111-111111111111'], 'r'), $f->server))->toThrow(InvalidPlan::class);
});

function contentVersion(string $file = 'WorldEdit.jar'): ContentVersion
{
    return new ContentVersion('v1', 'WorldEdit', $file, 'https://cdn.example/we.jar', sha1('downloaded:https://cdn.example/we.jar'), null, ['1.21'], ['paper'], 'EngineHub', 'modrinth', true);
}

test('test_content_install_pulls_into_plugins_and_verifies_file_and_hash', function () {
    $f = F::make();
    $f->resolver->result = new ResolvedContent(contentVersion(), 'plugins', true, []);

    [, $ok] = runStep($f, StepType::ContentInstall, ['source' => 'modrinth', 'project_id' => 'p', 'version_id' => 'v1']);

    expect($ok)->toBeTrue()->and($f->gateway->pulls)->toBe([['url' => 'https://cdn.example/we.jar', 'directory' => 'plugins', 'fileName' => 'WorldEdit.jar']]);
});

test('test_content_install_refuses_incompatible_changed_download_or_missing_base', function () {
    $f = F::make();
    $h = app(StepHandlerRegistry::class)->get(StepType::ContentInstall);
    $params = ['source' => 'modrinth', 'project_id' => 'p', 'version_id' => 'v1'];

    $f->resolver->result = new ResolvedContent(contentVersion(), 'plugins', false, ['wrong loader']);
    expect(fn () => $h->validate(new PlanStep(0, StepType::ContentInstall, $params, 'r'), $f->server))->toThrow(InvalidPlan::class);

    $f->resolver->result = new ResolvedContent(contentVersion(), 'plugins', true, []);
    $step = (new PlanStep(0, StepType::ContentInstall, $params, 'r'));
    $previewed = $step->withPreview($h->preview($step, $f->server));
    expect(fn () => $h->execute($step, $f->server))->toThrow(InvalidPlan::class); // no base hash

    $f->resolver->result = new ResolvedContent(contentVersion('Other.jar'), 'plugins', true, []);
    expect(fn () => $h->execute($previewed, $f->server))->toThrow(InvalidPlan::class); // download changed
    expect($f->gateway->pulls)->toBe([]);
});

test('test_content_remove_deletes_only_jars_inside_plugins_or_mods', function () {
    $f = F::make();
    $f->gateway->put('plugins/Old.jar', 'j')->put('plugins/Old/config.yml', 'c')->put('world/level.dat', 'w');

    [, $ok, $step, $handler] = runStep($f, StepType::ContentRemove, ['path' => 'plugins/Old.jar']);
    expect($ok)->toBeTrue()->and($f->gateway->files)->not->toHaveKey('plugins/Old.jar')->and($handler->backupKind($step))->toBe(BackupKind::Full);

    foreach (['plugins/Old/config.yml', 'world/level.dat', 'plugins'] as $bad) {
        expect(fn () => $handler->validate(new PlanStep(0, StepType::ContentRemove, ['path' => $bad], 'r'), $f->server))->toThrow(InvalidPlan::class);
    }
});

test('test_content_install_preview_shows_the_project_and_the_full_url_with_control_characters_encoded', function () {
    $f = F::make();
    $url = 'https://files.example.com/'.str_repeat('a', 200)."/x.jar\n\u{202E}evil";
    $version = new ContentVersion('v1', 'X', 'x.jar', $url, null, null, [], [], 'a', 'direct_url', false);
    $f->resolver->result = new ResolvedContent($version, 'plugins', true, []);
    $step = new PlanStep(0, StepType::ContentInstall, ['source' => 'direct_url', 'project_id' => 'owner/repo', 'version_id' => 'v1'], 'r');

    $summary = app(StepHandlerRegistry::class)->get(StepType::ContentInstall)->preview($step, $f->server)->summary;

    expect($summary)->toContain('owner/repo')->toContain(str_repeat('a', 200).'/x.jar%0A%E2%80%AEevil');
});

test('test_content_install_reads_the_download_back_with_the_hash_cap', function () {
    $f = F::make();
    $content = 'downloaded:https://cdn.example/we.jar';
    $version = new ContentVersion('v1', 'WE', 'WE.jar', 'https://cdn.example/we.jar', sha1($content), null, [], [], 'a', 'modrinth', true);
    $f->resolver->result = new ResolvedContent($version, 'plugins', true, []);

    [, $ok] = runStep($f, StepType::ContentInstall, ['source' => 'modrinth', 'project_id' => 'p', 'version_id' => 'v1']);

    expect($ok)->toBeTrue()->and($f->gateway->readLimits['plugins/WE.jar'])->toBe((int) config('minepilot.content_hash_max_bytes'));
});

test('test_content_install_removes_a_download_it_cannot_check', function (bool $failDeletes) {
    $f = F::make();
    $f->resolver->result = new ResolvedContent(contentVersion(), 'plugins', true, []);
    $handler = app(StepHandlerRegistry::class)->get(StepType::ContentInstall);
    $step = new PlanStep(0, StepType::ContentInstall, ['source' => 'modrinth', 'project_id' => 'p', 'version_id' => 'v1'], 'r');
    $step = $step->withPreview($handler->preview($step, $f->server));
    $f->gateway->failReads = true;
    $f->gateway->failDeletes = $failDeletes;

    expect(fn () => $handler->execute($step, $f->server))->toThrow($failDeletes ? InvalidPlan::class : GatewayFailure::class)
        ->and($f->gateway->deleted)->toBe($failDeletes ? [] : ['plugins/WorldEdit.jar']);
})->with([false, true]);

test('test_content_install_removes_a_download_the_node_did_not_confirm', function () {
    $f = F::make();
    $f->resolver->result = new ResolvedContent(contentVersion(), 'plugins', true, []);
    $handler = app(StepHandlerRegistry::class)->get(StepType::ContentInstall);
    $step = new PlanStep(0, StepType::ContentInstall, ['source' => 'modrinth', 'project_id' => 'p', 'version_id' => 'v1'], 'r');
    $step = $step->withPreview($handler->preview($step, $f->server));
    $f->gateway->timeoutPulls = true;

    expect(fn () => $handler->execute($step, $f->server))->toThrow(InvalidPlan::class)
        ->and($f->gateway->deleted)->toBe(['plugins/WorldEdit.jar']);
});

test('test_file_write_keeps_windows_line_endings_and_shows_only_real_changes', function () {
    $f = F::make();
    $f->gateway->put('a.yml', "a: 1\r\nb: 2\r\n");

    [, $ok, $step] = runStep($f, StepType::FileWrite, ['path' => 'a.yml', 'content' => "a: 1\nb: 3\n"]);

    expect($ok)->toBeTrue()->and($f->gateway->files['a.yml'])->toBe("a: 1\r\nb: 3\r\n")
        ->and($step->preview->diff)->not->toContain('-a: 1');
});

test('test_file_write_refuses_a_file_that_is_not_utf8', function () {
    $f = F::make();
    $f->gateway->put('a.yml', "motd: \xFC\n");

    expect(fn () => runStep($f, StepType::FileWrite, ['path' => 'a.yml', 'content' => "motd: ?\n"]))->toThrow(InvalidPlan::class);
    expect($f->gateway->files['a.yml'])->toBe("motd: \xFC\n");
});

test('test_a_download_without_a_checksum_must_be_an_archive', function (string $content, bool $fine) {
    $f = F::make();
    $version = new ContentVersion('v1', 'X', 'x.jar', 'https://files.example.com/x.jar', null, null, [], [], 'a', 'spiget', true);
    $f->resolver->result = new ResolvedContent($version, 'plugins', true, []);
    $f->gateway->pullContent = $content;
    $run = fn () => runStep($f, StepType::ContentInstall, ['source' => 'spiget', 'project_id' => '1', 'version_id' => 'v1']);

    $fine ? expect($run()[1])->toBeTrue() : expect($run)->toThrow(InvalidPlan::class);
    expect($f->gateway->deleted)->toBe($fine ? [] : ['plugins/x.jar']);
})->with([["PK\x03\x04jar", true], ['Not found', false]]);

test('test_a_restart_that_is_over_before_the_first_poll_is_seen', function (ServerResources $before) {
    $f = F::make();
    $f->gateway->resources = $before;
    $f->gateway->onPower = fn () => $f->gateway->resources = new ServerResources('running', uptimeSeconds: 1);

    [, $ok] = runStep($f, StepType::Power, ['action' => 'restart']);

    expect($ok)->toBeTrue()->and($f->sleeper->total)->toBe(0);
})->with([
    'was running' => [new ServerResources('running', uptimeSeconds: 500)],
    'was offline' => [new ServerResources('offline')],
]);

test('test_file_write_refuses_content_that_grows_over_the_limit_with_windows_line_endings', function () {
    config()->set('minepilot.max_file_read_bytes', 20);
    $f = F::make();
    $f->gateway->put('a.yml', "a\r\nb\r\n");

    expect(fn () => runStep($f, StepType::FileWrite, ['path' => 'a.yml', 'content' => str_repeat("a\n", 9)]))->toThrow(InvalidPlan::class)
        ->and($f->gateway->writeLog)->toBe([]);
});
