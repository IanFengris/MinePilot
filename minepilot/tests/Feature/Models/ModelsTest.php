<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;
use MinePilot\Models\ChangeRecord;
use MinePilot\Models\EggMapping;
use MinePilot\Models\FileSnapshot;
use MinePilot\Models\InstallSource;
use MinePilot\Models\ServerSettings;

test('test_all_tables_exist', function () {
    foreach ([
        'minepilot_ai_connections', 'minepilot_change_records', 'minepilot_file_snapshots',
        'minepilot_egg_mappings', 'minepilot_install_sources', 'minepilot_server_settings',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    expect(Schema::hasColumns('minepilot_change_records', ['execution_id', 'conversation_id']))->toBeTrue();
});

test('test_credentials_are_encrypted_at_rest_and_hidden', function () {
    $connection = AiConnection::factory()->create([
        'provider' => ProviderType::OpenAi,
        'credentials' => ['api_key' => 'sk-super-secret-value-123456'],
    ]);

    $raw = (string) DB::table('minepilot_ai_connections')->where('id', $connection->id)->value('credentials');

    expect($raw)->not->toContain('sk-super-secret')
        ->and($connection->fresh()->credentials)->toBe(['api_key' => 'sk-super-secret-value-123456'])
        ->and($connection->toArray())->not->toHaveKey('credentials')
        ->and($connection->toJson())->not->toContain('sk-super-secret');
});

test('test_install_source_api_key_is_encrypted', function () {
    $source = InstallSource::factory()->create(['key' => 'curseforge', 'api_key' => 'cf-key-plain']);

    $raw = (string) DB::table('minepilot_install_sources')->where('id', $source->id)->value('api_key');

    expect($raw)->not->toContain('cf-key-plain')
        ->and($source->fresh()->api_key)->toBe('cf-key-plain');
});

test('test_connection_is_unique_per_user_and_provider', function () {
    $first = AiConnection::factory()->create();

    expect(fn () => AiConnection::factory()->create([
        'user_id' => $first->user_id,
        'provider' => $first->provider,
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

test('test_change_record_idempotency_key_is_unique', function () {
    $record = ChangeRecord::factory()->create();

    expect(fn () => ChangeRecord::factory()->create([
        'execution_id' => $record->execution_id,
        'step_index' => $record->step_index,
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

test('test_factories_build_related_models', function () {
    $snapshot = FileSnapshot::factory()->create();

    expect($snapshot->changeRecord)->toBeInstanceOf(ChangeRecord::class)
        ->and($snapshot->server_id)->toBe($snapshot->changeRecord->server_id)
        ->and(EggMapping::factory()->create()->enabled)->toBeTrue()
        ->and(ServerSettings::factory()->create()->snapshot_retention_days)->toBe(30);
});
