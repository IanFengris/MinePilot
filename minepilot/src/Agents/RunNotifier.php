<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\MessageRole;
use MinePilot\Support\Clock;
use Throwable;

/**
 * Tells the user (database notification) that a run needs approval, finished or failed, in case they are on
 * another page (plan 3.2 step 7). Only if the server panel has database notifications. It NEVER fails the
 * job: any error is logged (class name only) and dropped.
 */
final class RunNotifier
{
    /** Id of Pelican's server panel, the one that shows the AI Assistant page. */
    private const PANEL_ID = 'server';

    public function __construct(private readonly Clock $clock)
    {
    }

    public function needsApproval(User $user): void
    {
        $this->send($user, 'needs_approval');
    }

    public function failed(User $user): void
    {
        $this->send($user, 'failed');
    }

    /** Only for turns that took a while; a quick answer on the open page needs no notification. */
    public function finished(User $user, ConversationState $state): void
    {
        $startedAt = null;
        foreach (array_reverse($state->messages) as $message) {
            if ($message->role === MessageRole::User) {
                $startedAt = $message->createdAt;
                break;
            }
        }

        $seconds = $startedAt === null ? 0 : $startedAt->diffInSeconds($this->clock->now(), true);
        if ($seconds >= (int) config('minepilot.chat_notify_after_seconds')) {
            $this->send($user, 'finished');
        }
    }

    private function send(User $user, string $key): void
    {
        if (! config('minepilot.chat_notifications')) {
            return;
        }

        try {
            if (! Filament::getPanel(self::PANEL_ID)->hasDatabaseNotifications()) {
                return;
            }
            Notification::make()->title(__('minepilot::chat.notifications.'.$key))->sendToDatabase($user);
        } catch (Throwable $error) {
            Log::channel((string) config('minepilot.log_channel'))->info('minepilot notification skipped', ['exception' => $error::class]);
        }
    }
}
