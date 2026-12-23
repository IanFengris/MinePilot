<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Enums\PowerAction;
use MinePilot\Enums\StepType;

/**
 * The strict JSON schema of propose_plan: one "anyOf" branch per step type with exactly that type's
 * params (additionalProperties false everywhere). Data only.
 */
final class PlanStepSchemas
{
    /** @return array<string, mixed> */
    public function planSchema(): array
    {
        $branches = [];
        foreach (StepType::cases() as $type) {
            $branches[] = $this->stepSchema($type);
        }

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['title', 'steps'],
            'properties' => [
                'title' => ['type' => 'string', 'maxLength' => (int) config('minepilot.plan_title_max_length', 200)],
                'steps' => ['type' => 'array', 'minItems' => 1, 'items' => ['anyOf' => $branches]],
                'exclusions' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function stepSchema(StepType $type): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['type', 'params', 'reason'],
            'properties' => [
                'type' => ['type' => 'string', 'enum' => [$type->value]],
                'params' => $this->params($type),
                'reason' => ['type' => 'string'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function params(StepType $type): array
    {
        $string = ['type' => 'string'];

        $properties = match ($type) {
            StepType::FileWrite, StepType::FileCreate => ['path' => $string, 'content' => $string],
            StepType::FileDelete => ['paths' => ['type' => 'array', 'minItems' => 1, 'items' => $string]],
            StepType::FileRename => ['from' => $string, 'to' => $string],
            StepType::ArchiveExtract, StepType::ContentRemove => ['path' => $string],
            StepType::ConsoleCommand => ['command' => $string],
            StepType::Power => ['action' => ['type' => 'string', 'enum' => array_map(
                static fn (PowerAction $a): string => $a->value,
                PowerAction::cases(),
            )]],
            StepType::BackupCreate => ['name' => $string],
            StepType::BackupRestore => ['backup_uuid' => $string],
            StepType::ContentInstall => ['source' => $string, 'project_id' => $string, 'version_id' => $string],
        };

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => array_keys($properties),
            'properties' => $properties,
        ];
    }
}
