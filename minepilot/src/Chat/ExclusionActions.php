<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use MinePilot\Exceptions\InvalidChatInput;
use MinePilot\Exceptions\StalePendingAnswer;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\PlanService;

/** The user's own "do not touch" list: add, remove and clear. Each change is bound to the conversation shown. */
final class ExclusionActions
{
    public function __construct(private readonly PlanService $plans)
    {
    }

    /** @throws InvalidChatInput|StalePendingAnswer */
    public function add(User $user, Server $server, ConversationRef $ref, string $exclusion): void
    {
        $exclusion = trim($exclusion);
        if ($exclusion === '') {
            throw new InvalidChatInput(InvalidChatInput::EMPTY_EXCLUSION);
        }
        if (mb_strlen($exclusion) > (int) config('minepilot.plan_text_max_length')) {
            throw new InvalidChatInput(InvalidChatInput::EXCLUSION_TOO_LONG);
        }

        $this->change($user, $server, $ref, static function (array $current) use ($exclusion): array {
            if (! in_array($exclusion, $current, true) && count($current) >= (int) config('minepilot.conversation_max_exclusions')) {
                throw new InvalidChatInput(InvalidChatInput::EXCLUSIONS_FULL);
            }

            return [...$current, $exclusion];
        });
    }

    /** @throws StalePendingAnswer */
    public function remove(User $user, Server $server, ConversationRef $ref, string $exclusion): void
    {
        $this->change($user, $server, $ref, static fn (array $current): array => array_values(array_diff($current, [$exclusion])));
    }

    /** @throws StalePendingAnswer */
    public function clear(User $user, Server $server, ConversationRef $ref): void
    {
        $this->change($user, $server, $ref, static fn (): array => []);
    }

    /** @param \Closure(list<string>): list<string> $change */
    private function change(User $user, Server $server, ConversationRef $ref, \Closure $change): void
    {
        if (! $this->plans->changeExclusions($user, $server, $ref, $change)) {
            throw new StalePendingAnswer();
        }
    }
}
