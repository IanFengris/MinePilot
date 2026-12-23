<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\ProviderType;
use MinePilot\Enums\RunStatus;
use MinePilot\Plans\Plan;

/**
 * All business state of one conversation (plan section 7). A plain PHP object, serialised with
 * toArray()/fromArray() into the cache. Never Eloquent; mutate only inside ConversationStore::update().
 */
final class ConversationState
{
    /**
     * @param  list<StoredMessage>  $messages
     * @param  list<ReadGrant>  $readGrants
     * @param  array<string, Plan>  $plans
     * @param  list<string>  $exclusions
     * @param  list<ActivityEvent>  $activity
     * @param  array<string, Usage>  $usageByAgent
     * @param  array<string, list<StoredMessage>>  $subagents  message lists of subagents, by agent id
     */
    public function __construct(
        public readonly string $id,
        public readonly int $userId,
        public readonly int $serverId,
        public CarbonImmutable $updatedAt,
        public ChatMode $mode = ChatMode::Ask,
        public string $modelSelection = 'auto',
        public ProviderType $provider = ProviderType::OpenAi,
        public RunStatus $runStatus = RunStatus::Idle,
        public string $runId = '',
        public bool $cancelRequested = false,
        public array $messages = [],
        public ?string $summary = null,
        public int $summarizedUntil = 0,
        public array $readGrants = [],
        public array $plans = [],
        public array $exclusions = [],
        public ?PendingInteraction $pending = null,
        public array $activity = [],
        public array $usageByAgent = [],
        public array $subagents = [],
        public int $stepCounter = 0,
        public int $version = 0,
    ) {
    }

    public static function create(int $userId, int $serverId, CarbonImmutable $now): self
    {
        return new self((string) Str::uuid(), $userId, $serverId, $now, runId: (string) Str::uuid());
    }

    public function hasReadGrant(string $path): bool
    {
        foreach ($this->readGrants as $grant) {
            if ($grant->covers($path)) {
                return true;
            }
        }

        return false;
    }

    /** The plan the user can still approve, if any. */
    public function openPlan(): ?Plan
    {
        foreach ($this->plans as $plan) {
            if ($plan->status === PlanStatus::AwaitingApproval) {
                return $plan;
            }
        }

        return null;
    }

    public function addUsage(string $agentId, Usage $usage): void
    {
        $this->usageByAgent[$agentId] = isset($this->usageByAgent[$agentId])
            ? $this->usageByAgent[$agentId]->plus($usage)
            : $usage;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->userId,
            'server_id' => $this->serverId,
            'mode' => $this->mode->value,
            'model_selection' => $this->modelSelection,
            'provider' => $this->provider->value,
            'run_status' => $this->runStatus->value,
            'run_id' => $this->runId,
            'cancel_requested' => $this->cancelRequested,
            'messages' => array_map(static fn (StoredMessage $m): array => $m->toArray(), $this->messages),
            'summary' => $this->summary,
            'summarized_until' => $this->summarizedUntil,
            'read_grants' => array_map(static fn (ReadGrant $g): array => $g->toArray(), $this->readGrants),
            'plans' => array_map(static fn (Plan $p): array => $p->toArray(), $this->plans),
            'exclusions' => $this->exclusions,
            'pending' => $this->pending?->toArray(),
            'activity' => array_map(static fn (ActivityEvent $e): array => $e->toArray(), $this->activity),
            'usage_by_agent' => array_map(static fn (Usage $u): array => $u->toArray(), $this->usageByAgent),
            'subagents' => array_map(
                static fn (array $list): array => array_map(static fn (StoredMessage $m): array => $m->toArray(), $list),
                $this->subagents,
            ),
            'step_counter' => $this->stepCounter,
            'version' => $this->version,
            'updated_at' => $this->updatedAt->toIso8601String(),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            userId: (int) $data['user_id'],
            serverId: (int) $data['server_id'],
            updatedAt: CarbonImmutable::parse((string) $data['updated_at']),
            mode: ChatMode::from((string) $data['mode']),
            modelSelection: (string) ($data['model_selection'] ?? 'auto'),
            provider: ProviderType::from((string) $data['provider']),
            runStatus: RunStatus::from((string) $data['run_status']),
            runId: (string) ($data['run_id'] ?? ''),
            cancelRequested: (bool) ($data['cancel_requested'] ?? false),
            messages: self::mapList($data['messages'] ?? [], StoredMessage::fromArray(...)),
            summary: isset($data['summary']) ? (string) $data['summary'] : null,
            summarizedUntil: (int) ($data['summarized_until'] ?? 0),
            readGrants: self::mapList($data['read_grants'] ?? [], ReadGrant::fromArray(...)),
            plans: array_map(Plan::fromArray(...), (array) ($data['plans'] ?? [])),
            exclusions: array_values(array_map('strval', (array) ($data['exclusions'] ?? []))),
            pending: isset($data['pending']) ? PendingInteraction::fromArray((array) $data['pending']) : null,
            activity: self::mapList($data['activity'] ?? [], ActivityEvent::fromArray(...)),
            usageByAgent: array_map(Usage::fromArray(...), (array) ($data['usage_by_agent'] ?? [])),
            subagents: array_map(
                static fn (array $list): array => self::mapList($list, StoredMessage::fromArray(...)),
                (array) ($data['subagents'] ?? []),
            ),
            stepCounter: (int) ($data['step_counter'] ?? 0),
            version: (int) ($data['version'] ?? 0),
        );
    }

    /**
     * @template T
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @param  callable(array<string, mixed>): T  $factory
     * @return list<T>
     */
    private static function mapList(array $items, callable $factory): array
    {
        return array_values(array_map($factory, $items));
    }
}
