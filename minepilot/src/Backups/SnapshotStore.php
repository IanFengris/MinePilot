<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use MinePilot\Exceptions\BackupFailed;

/**
 * Reads and writes snapshots, encrypted with the panel's APP_KEY, on the private snapshot disk (default: local).
 * Layout: minepilot/snapshots/{server_uuid}/{change_uuid}.bin (several files of one change get a numeric suffix).
 * Holds no state and never talks to the server.
 */
final class SnapshotStore
{
    /** @throws BackupFailed */
    public function put(string $serverUuid, string $changeUuid, int $position, string $content): string
    {
        $name = $position === 0 ? $changeUuid : $changeUuid.'-'.$position;
        $path = trim((string) config('minepilot.snapshot_path'), '/').'/'.$serverUuid.'/'.$name.'.bin';

        if (! $this->disk()->put($path, Crypt::encryptString($content))) {
            throw new BackupFailed('Snapshot could not be stored');
        }

        return $path;
    }

    public function exists(string $diskPath): bool
    {
        return $this->disk()->exists($diskPath);
    }

    /** Callers compare the result with the recorded sha256: with a replaced APP_KEY it is not the original text. */
    public function get(string $diskPath): ?string
    {
        $stored = $this->disk()->get($diskPath);

        try {
            return $stored === null ? null : Crypt::decryptString($stored);
        } catch (DecryptException) {
            return $stored; // stored before snapshots were encrypted
        }
    }

    public function size(string $diskPath): int
    {
        return $this->disk()->size($diskPath);
    }

    public function delete(string $diskPath): void
    {
        $this->disk()->delete($diskPath);
    }

    public function lastModified(string $diskPath): int
    {
        return $this->disk()->lastModified($diskPath);
    }

    /**
     * Every snapshot file on the disk, never anything outside the snapshot folder.
     *
     * @return iterable<list<string>>
     */
    public function chunks(int $size = 500): iterable
    {
        $root = trim((string) config('minepilot.snapshot_path'), '/');
        if ($root === '') {
            return;
        }

        foreach ($this->disk()->directories($root) as $directory) {
            $files = array_values(array_filter(
                $this->disk()->files($directory),
                static fn (string $file): bool => str_ends_with($file, '.bin'),
            ));

            yield from array_chunk($files, $size);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('minepilot.snapshot_disk'));
    }
}
