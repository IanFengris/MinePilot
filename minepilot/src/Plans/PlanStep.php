<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepPreview;

/** One step of a plan. Immutable; use the with*() methods to derive changed copies. */
final readonly class PlanStep
{
    /** @param array<string, mixed> $params */
    public function __construct(
        public int $index,
        public StepType $type,
        public array $params,
        public string $reason,
        public RiskLevel $risk = RiskLevel::Low,
        public ?StepPreview $preview = null,
        public ?string $baseSha256 = null,
    ) {
    }

    public function withIndex(int $index): self
    {
        return new self($index, $this->type, $this->params, $this->reason, $this->risk, $this->preview, $this->baseSha256);
    }

    public function withRisk(RiskLevel $risk): self
    {
        return new self($this->index, $this->type, $this->params, $this->reason, $risk, $this->preview, $this->baseSha256);
    }

    /** Stores the preview and copies its base hash onto the step. */
    public function withPreview(StepPreview $preview): self
    {
        return new self($this->index, $this->type, $this->params, $this->reason, $this->risk, $preview, $preview->baseSha256);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'type' => $this->type->value,
            'params' => $this->params,
            'reason' => $this->reason,
            'risk' => $this->risk->value,
            'preview' => $this->preview?->toArray(),
            'base_sha256' => $this->baseSha256,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (int) $data['index'],
            StepType::from((string) $data['type']),
            (array) ($data['params'] ?? []),
            (string) ($data['reason'] ?? ''),
            RiskLevel::from((string) ($data['risk'] ?? RiskLevel::Low->value)),
            isset($data['preview']) ? StepPreview::fromArray((array) $data['preview']) : null,
            isset($data['base_sha256']) ? (string) $data['base_sha256'] : null,
        );
    }
}
