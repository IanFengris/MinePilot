<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Str;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Models\ChangeRecord;
use Throwable;

/**
 * The only writer of ChangeRecord rows. A record is opened as "verification pending" BEFORE a change runs,
 * so a crash can never leave an unrecorded change, and it is closed afterwards.
 * Stores user-safe error texts only, never file contents or raw exception messages.
 */
final class ChangeRecorder
{
    private const SUMMARY_MAX = 500;

    public function find(string $executionId, int $stepIndex): ?ChangeRecord
    {
        return ChangeRecord::query()
            ->where('execution_id', $executionId)
            ->where('step_index', $stepIndex)
            ->first();
    }

    public function open(
        Server $server,
        User $user,
        string $planHash,
        int $stepIndex,
        StepType $type,
        ?string $targetPath,
        string $summary,
        string $executionId,
        ?string $conversationId,
    ): ChangeRecord {
        return ChangeRecord::query()->create([
            'uuid' => (string) Str::uuid(),
            'server_id' => $server->id,
            'user_id' => $user->id,
            'plan_hash' => $planHash,
            'step_index' => $stepIndex,
            'step_type' => $type,
            'target_path' => $targetPath,
            'summary' => Str::limit($summary, self::SUMMARY_MAX, ''),
            'status' => ChangeStatus::VerificationPending,
            'execution_id' => $executionId,
            'conversation_id' => $conversationId,
        ]);
    }

    /** Call right before the change runs: from here on the files may differ from their snapshots. */
    public function started(ChangeRecord $record): void
    {
        $record->snapshots()->update(['after_sha256' => null]);
    }

    public function complete(ChangeRecord $record, ChangeStatus $status, ?string $afterSha256, ?string $backupUuid): void
    {
        $record->update([
            'status' => $status,
            'after_sha256' => $afterSha256,
            'backup_uuid' => $backupUuid ?? $record->backup_uuid,
        ]);
    }

    /** Sets the target for steps that only know it after running (content_install); root-relative, normalised. */
    public function setTarget(ChangeRecord $record, ?string $path): void
    {
        if ($path !== null) {
            $record->update(['target_path' => $path]);
        }
    }

    public function fail(ChangeRecord $record, Throwable $error): void
    {
        $record->update([
            'status' => ChangeStatus::Failed,
            'error' => $error instanceof MinePilotException ? $error->userMessage() : $error::class,
        ]);
    }
}
