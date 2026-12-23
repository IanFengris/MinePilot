<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Conversation\Context\PlanDigest;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanStep;
use MinePilot\Security\RedactionRules;
use MinePilot\Security\SecretRedactor;

function digestPlan(string $summary, string $diff, string $reason = 'Lower the view distance'): Plan
{
    $step = new PlanStep(0, StepType::FileWrite, ['path' => 'server.properties', 'content' => 'x'], $reason, RiskLevel::Low, new StepPreview($summary, $diff, 'abc'), 'abc');

    return new Plan('p1', 'Tune server', [$step], ['plugins/keep'], PlanStatus::AwaitingApproval, 'hash', [], 1, now()->toImmutable());
}

test('test_the_digest_lists_title_steps_and_exclusions_but_never_the_diff', function () {
    $digest = (new PlanDigest(new SecretRedactor(new RedactionRules())))->describe(digestPlan('Edit server.properties', "-rcon.password=hunter2\n+view-distance=10"));

    expect($digest)->toContain('Tune server', 'Edit file', 'Lower the view distance', 'plugins/keep')
        ->not->toContain('hunter2')->not->toContain('view-distance=10');
});

test('test_secrets_in_the_summary_and_reason_are_redacted_and_text_is_cut', function () {
    $secret = 'sk-'.str_repeat('z', 30);
    $digest = (new PlanDigest(new SecretRedactor(new RedactionRules())))->describe(digestPlan("Key $secret", '', "Because $secret ".str_repeat('x', 1000)));

    expect($digest)->not->toContain($secret)->toContain('«redacted:');
    expect(mb_strlen($digest))->toBeLessThan(1500);
});
