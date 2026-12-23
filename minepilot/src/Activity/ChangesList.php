<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Backups\ChangeDiff;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Models\ChangeRecord;

/**
 * The applied ChangeRecords of this conversation with a diff (snapshot before vs. file now) for each.
 * SECURITY: a diff and a summary show file content, so both need read access to that path; otherwise only
 * a generic line is returned. The conversation must belong to the given user and server.
 */
final class ChangesList
{
    public function __construct(private readonly AccessGuard $access, private readonly ChangeDiff $diffs)
    {
    }

    /** @return list<ChangeItem> */
    public function build(ConversationState $state, User $user, Server $server): array
    {
        if ($state->userId !== $user->id || $state->serverId !== $server->id) {
            return [];
        }

        $records = ChangeRecord::query()
            ->where('conversation_id', $state->id)
            ->where('server_id', $server->id)
            ->where('user_id', $user->id)
            ->where('status', ChangeStatus::Applied)
            ->withExists('snapshots')
            ->orderByDesc('id') // the newest ones, shown oldest first
            ->limit((int) config('minepilot.activity_changes_max'))
            ->get()
            ->reverse();

        return $records->map(fn (ChangeRecord $record): ChangeItem => $this->item($record, $user, $server))->values()->all();
    }

    private function item(ChangeRecord $record, User $user, Server $server): ChangeItem
    {
        $path = (string) $record->target_path;
        $at = $record->created_at->toImmutable();
        $step = $record->step_type->label();

        if ($path === '' || ! $this->access->canRead($user, $server, $path)) {
            return new ChangeItem((string) $record->uuid, __('minepilot::history.columns.summary_generic', ['step' => $step]), null, $step, $at, null, __('minepilot::activity.changes.no_permission'));
        }
        if (! $record->snapshots_exists) {
            return new ChangeItem((string) $record->uuid, $record->summary, $path, $step, $at, null, __('minepilot::history.diff.empty'));
        }

        $view = $this->diffs->build($record);

        return new ChangeItem((string) $record->uuid, $record->summary, $path, $step, $at, $view->diff, $view->note);
    }
}
