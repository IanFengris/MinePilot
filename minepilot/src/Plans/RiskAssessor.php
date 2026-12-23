<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Enums\PowerAction;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Security\CommandNames;

/**
 * Decides the risk label shown on a step. Derived only from the step itself, so the label can never be
 * chosen by the AI. Never executes anything.
 */
final class RiskAssessor
{
    /** First words of console commands that can lock players out, kill players or stop the server. */
    private const DANGEROUS_COMMANDS = ['stop', 'op', 'deop', 'ban', 'ban-ip', 'pardon', 'pardon-ip', 'kick', 'kill', 'whitelist', 'save-off'];

    public function assess(PlanStep $step): RiskLevel
    {
        return match ($step->type) {
            StepType::BackupRestore, StepType::FileDelete, StepType::ContentRemove => RiskLevel::High,
            StepType::FileWrite, StepType::ArchiveExtract, StepType::ContentInstall => RiskLevel::Medium,
            StepType::Power => ($step->params['action'] ?? '') === PowerAction::Start->value ? RiskLevel::Low : RiskLevel::Medium,
            StepType::ConsoleCommand => $this->command((string) ($step->params['command'] ?? '')),
            StepType::FileCreate, StepType::FileRename, StepType::BackupCreate => RiskLevel::Low,
        };
    }

    private function command(string $command): RiskLevel
    {
        return array_intersect(CommandNames::of($command), self::DANGEROUS_COMMANDS) === [] ? RiskLevel::Medium : RiskLevel::High;
    }
}
