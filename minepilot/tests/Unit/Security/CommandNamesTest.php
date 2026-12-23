<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Enums\AiPermission;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\RiskAssessor;
use MinePilot\Plans\StepHandlers\ConsoleCommandHandler;
use MinePilot\Security\CommandNames;
use MinePilot\Tests\Fakes\FakeServerGateway;

test('test_namespaces_slashes_and_execute_run_are_seen_through', function (string $command) {
    $step = new PlanStep(0, StepType::ConsoleCommand, ['command' => $command], 'r');

    expect(CommandNames::of($command))->toContain('op')
        ->and((new RiskAssessor())->assess($step))->toBe(RiskLevel::High)
        ->and((new ConsoleCommandHandler(new FakeServerGateway()))->requiredPermissions($step))->toContain(AiPermission::PlayerManage);
})->with([
    'op X', '/op X', 'minecraft:op X', '/bukkit:OP X', 'execute as @a run minecraft:op X',
    'execute if entity @e[name="a run b"] run op X', 'execute as @a run execute at @s run op X',
]);

test('test_a_word_run_outside_execute_is_not_a_command', function () {
    expect(CommandNames::of('say run op now'))->toBe(['say']);
});
