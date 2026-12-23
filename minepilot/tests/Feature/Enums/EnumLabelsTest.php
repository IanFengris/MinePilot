<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\BackupKind;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\Edition;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\PowerAction;
use MinePilot\Enums\ProviderType;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\RunStatus;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Enums\StepType;

dataset('labelled enums', [
    AiPermission::class, ActivityStatus::class, ActivityType::class, AgentRole::class, AuthType::class,
    BackupKind::class, ChangeStatus::class, ChatMode::class, Edition::class, MessageRole::class,
    ModelTier::class, PendingType::class, PlanStatus::class, PowerAction::class, ProviderType::class,
    RiskLevel::class, RunStatus::class, ServerSoftware::class, StepType::class,
]);

test('test_every_enum_case_has_a_translated_label', function (string $enum) {
    foreach ($enum::cases() as $case) {
        $label = $case->label();
        expect($label)->not->toBe('')
            ->and($label)->not->toStartWith('minepilot::');
    }
})->with('labelled enums');

test('test_enum_values_are_snake_case', function (string $enum) {
    foreach ($enum::cases() as $case) {
        expect($case->value)->toMatch('/^[a-z0-9]+(_[a-z0-9]+)*$/');
    }
})->with('labelled enums');

test('test_ai_permission_values_lists_every_case', function () {
    expect(AiPermission::values())->toBe([
        'use', 'file_read', 'file_write', 'file_create', 'file_delete', 'console_read',
        'console_command', 'content_manage', 'backup_manage', 'backup_restore', 'power', 'player_manage',
    ]);
});

test('test_provider_type_has_no_claude_login_and_chatgpt_uses_oauth', function () {
    expect(array_map(fn ($c) => $c->value, ProviderType::cases()))
        ->toBe(['openai', 'chatgpt_plan', 'anthropic', 'gemini', 'openrouter', 'ollama'])
        ->and(ProviderType::ChatGptPlan->defaultAuthType())->toBe(AuthType::OAuth)
        ->and(ProviderType::Anthropic->defaultAuthType())->toBe(AuthType::ApiKey);
});

test('test_step_type_major_follows_config', function () {
    config(['minepilot.major_step_types' => ['file_delete', 'backup_restore']]);

    expect(StepType::FileDelete->isMajor())->toBeTrue()
        ->and(StepType::ContentInstall->isMajor())->toBeFalse();
});

test('test_run_status_helpers', function () {
    expect(RunStatus::Running->isPolling())->toBeTrue()
        ->and(RunStatus::WaitingForUser->isPolling())->toBeFalse()
        ->and(RunStatus::Cancelling->isBusy())->toBeTrue();
});
