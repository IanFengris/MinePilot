<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server;

use App\Enums\BackupStatus;
use App\Enums\ServerState;
use App\Models\Backup;
use App\Models\Server;
use App\Models\User;
use App\Services\Backups\DownloadLinkService;
use App\Services\Backups\InitiateBackupService;
use App\Services\Backups\ServerRestoreService;
use Carbon\CarbonImmutable;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Server\Dto\BackupInfo;
use Throwable;

/**
 * Backup half of the Pelican gateway: lists, creates and restores Pelican backups.
 * Restore mirrors Api\Client\Servers\BackupController::restore (Panel 1.0.0). Never touches files.
 */
final class PelicanBackupGateway
{
    /** Matches nothing. With an empty list the node skips everything in the server's .pelicanignore instead. */
    private const IGNORE_NOTHING = '/.minepilot-ignore-nothing';

    public function __construct(
        private readonly DaemonRepositories $repositories,
        private readonly DaemonErrorMapper $errors,
        private readonly InitiateBackupService $initiateBackup,
        private readonly DownloadLinkService $downloadLinks,
        private readonly ServerRestoreService $restoreService,
    ) {
    }

    /** @return list<BackupInfo> */
    public function list(Server $server): array
    {
        // Backups are DB rows, no daemon call is needed.
        $rows = $server->backups()->orderByDesc('created_at')->get();

        return $rows->map(fn (Backup $b): BackupInfo => $this->toInfo($b))->values()->all();
    }

    public function create(Server $server, string $name): BackupInfo
    {
        // The node finishes the backup later; callers poll list() for completion.
        return $this->toInfo($this->errors->run(fn (): Backup => $this->initiateBackup->setIgnoredFiles([self::IGNORE_NOTHING])->handle($server, $name)));
    }

    public function restore(Server $server, string $backupUuid, User $actor): void
    {
        // SECURITY: the backup is looked up through the server relation, never by uuid alone.
        /** @var Backup $backup */
        $backup = $server->backups()->where('uuid', $backupUuid)->first()
            ?? throw new GatewayFailure('not_found');

        if ($server->status !== null) {
            throw new GatewayFailure('server_busy');
        }
        if ($backup->status !== BackupStatus::Successful) {
            throw new GatewayFailure('backup_not_restorable');
        }

        $this->errors->run(fn () => $this->restoreService->whileRestoring($backup, function () use ($server, $backup, $actor): void {
            if ($this->restoreService->isRestoringIntoNewServer($backup, $server->node_id)) {
                throw new GatewayFailure('server_busy');
            }
            $url = $this->downloadLinks->handle($backup, $actor);
            // Same as Pelican: block other panel actions while the node restores.
            $server->update(['status' => ServerState::RestoringBackup]);
            try {
                $this->repositories->backups($server)->restore($backup, $url, false);
            } catch (Throwable $e) {
                // The node did not take the job, so nobody else would ever clear the status.
                Server::query()->whereKey($server->id)->where('status', ServerState::RestoringBackup)->update(['status' => null]);
                $server->refresh();
                throw $e;
            }
        }));
    }

    public function toInfo(Backup $backup): BackupInfo
    {
        $created = $backup->created_at;

        return new BackupInfo(
            (string) $backup->uuid,
            (string) $backup->name,
            $backup->status !== BackupStatus::InProgress,
            $backup->status === BackupStatus::Successful,
            (int) $backup->bytes,
            $created === null ? null : CarbonImmutable::instance($created),
        );
    }
}
