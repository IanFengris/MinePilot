<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use MinePilot\Attachments\Dto\Attachment;
use MinePilot\Attachments\Dto\StoredAttachment;
use MinePilot\Attachments\Exceptions\InvalidAttachment;
use RuntimeException;

/**
 * Keeps attachments on the "local" disk under minepilot/attachments/{userId}/{serverId}/{uuid}, with a
 * "{uuid}.json" metadata file next to each; both are encrypted with the panel's APP_KEY. The user id is part of the path, so another user's id never resolves.
 */
final class AttachmentStore
{
    private const DISK = 'local';
    private const ROOT = 'minepilot/attachments';
    private const META_SUFFIX = '.json';

    public function put(
        int $userId,
        int $serverId,
        AttachmentKind $kind,
        string $name,
        string $mime,
        string $contents,
        ?string $sourcePath = null,
        ?string $grantedAt = null,
    ): Attachment {
        $id = (string) Str::uuid();
        $path = $this->directory($userId, $serverId).'/'.$id;
        $attachment = new Attachment($id, $name, $kind, strlen($contents), $mime);

        $stored = $this->disk()->put($path, Crypt::encryptString($contents))
            && $this->disk()->put($path.self::META_SUFFIX, Crypt::encrypt([...$attachment->toArray(), 'source_path' => $sourcePath, 'granted_at' => $grantedAt]));
        if (! $stored) {
            $this->delete($userId, $serverId, $id); // no half attachment is left behind
            throw new InvalidAttachment(InvalidAttachment::UPLOAD_FAILED);
        }

        return $attachment;
    }

    /** Null for unknown ids, ids of other users or servers and anything that is not a UUID (no path tricks). */
    public function find(int $userId, int $serverId, string $id): ?StoredAttachment
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        $path = $this->directory($userId, $serverId).'/'.$id;
        $meta = $this->disk()->exists($path) ? $this->meta($path.self::META_SUFFIX) : null;
        if ($meta === null) {
            return null;
        }

        $attachment = new Attachment(
            $id,
            (string) $meta['name'],
            AttachmentKind::from((string) $meta['kind']),
            (int) $meta['size'],
            (string) $meta['mime'],
        );

        return new StoredAttachment(
            $attachment,
            $path,
            isset($meta['source_path']) ? (string) $meta['source_path'] : null,
            isset($meta['granted_at']) ? (string) $meta['granted_at'] : null,
        );
    }

    /** @return list<StoredAttachment> every attachment of this user on this server */
    public function all(int $userId, int $serverId): array
    {
        $found = [];
        foreach ($this->disk()->files($this->directory($userId, $serverId)) as $file) {
            $stored = str_ends_with($file, self::META_SUFFIX) ? $this->find($userId, $serverId, basename($file, self::META_SUFFIX)) : null;
            if ($stored !== null) {
                $found[] = $stored;
            }
        }

        return $found;
    }

    public function contents(StoredAttachment $stored): string
    {
        return Crypt::decryptString((string) $this->disk()->get($stored->relativePath));
    }

    /**
     * Runs $read with the path of a decrypted copy (ZipArchive needs a real file). The copy is deleted afterwards.
     *
     * @template T
     *
     * @param  callable(string): T  $read
     * @return T
     */
    public function withDecryptedFile(StoredAttachment $stored, callable $read): mixed
    {
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('No temporary file could be created.');
        }

        try {
            fwrite($file, $this->contents($stored));

            return $read(stream_get_meta_data($file)['uri']);
        } finally {
            fclose($file);
        }
    }

    /** @return array<string, mixed>|null null when the file is missing or cannot be decrypted */
    private function meta(string $path): ?array
    {
        try {
            $meta = Crypt::decrypt((string) $this->disk()->get($path));
        } catch (DecryptException) {
            return null;
        }

        return is_array($meta) ? $meta : null;
    }

    public function count(int $userId, int $serverId): int
    {
        $metaFiles = array_filter(
            $this->disk()->files($this->directory($userId, $serverId)),
            static fn (string $file): bool => str_ends_with($file, self::META_SUFFIX),
        );

        return count($metaFiles);
    }

    public function deleteAll(int $userId, int $serverId): void
    {
        $this->disk()->deleteDirectory($this->directory($userId, $serverId));
    }

    /** Removes one attachment (content and metadata); anything that is not a UUID is ignored. */
    public function delete(int $userId, int $serverId, string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        $path = $this->directory($userId, $serverId).'/'.$id;
        $this->disk()->delete([$path, $path.self::META_SUFFIX]);
    }

    /** Every attachment of the user, whatever server it belongs to (logout purge; needs no cache index). */
    public function deleteAllForUser(int $userId): void
    {
        $this->disk()->deleteDirectory(self::ROOT.'/'.$userId);
    }

    /** Bytes (before encryption) of all attachments of the user, over all servers. */
    public function bytesForUser(int $userId): int
    {
        $bytes = 0;
        foreach ($this->disk()->allFiles(self::ROOT.'/'.$userId) as $file) {
            // The original size: encrypted files are bigger, and that must not eat up the user's quota.
            if (str_ends_with($file, self::META_SUFFIX)) {
                $bytes += (int) ($this->meta($file)['size'] ?? 0);
            }
        }

        return $bytes;
    }

    /**
     * Every (user, server) pair that has attachments on disk.
     *
     * @return list<array{0: int, 1: int}>
     */
    public function owners(): array
    {
        $owners = [];
        foreach ($this->disk()->directories(self::ROOT) as $userDir) {
            foreach ($this->disk()->directories($userDir) as $serverDir) {
                $owners[] = [(int) basename($userDir), (int) basename($serverDir)];
            }
        }

        return $owners;
    }

    /**
     * Deletes the attachments of one (user, server) whose files were last written before $cutoff (unix time),
     * except the ids in $keepIds. Removes the directory when nothing is left.
     *
     * @param  list<string>  $keepIds
     * @return int attachments deleted
     */
    public function pruneOlderThan(int $userId, int $serverId, int $cutoff, array $keepIds): int
    {
        $directory = $this->directory($userId, $serverId);
        $deleted = 0;

        foreach ($this->disk()->files($directory) as $file) {
            $id = basename($file, self::META_SUFFIX);
            if (in_array($id, $keepIds, true) || $this->disk()->lastModified($file) >= $cutoff) {
                continue;
            }
            $this->disk()->delete($file);
            $deleted += str_ends_with($file, self::META_SUFFIX) ? 0 : 1;
        }

        if ($this->disk()->files($directory) === []) {
            $this->disk()->deleteDirectory($directory);
        }

        return $deleted;
    }

    private function directory(int $userId, int $serverId): string
    {
        return self::ROOT.'/'.$userId.'/'.$serverId;
    }

    private function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
