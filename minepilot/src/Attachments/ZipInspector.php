<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

use MinePilot\Attachments\Exceptions\InvalidAttachment;
use ZipArchive;

/**
 * Looks into a zip WITHOUT extracting it. list() gives names and sizes only; readEntry() reads one text entry
 * into memory, capped. Entry names with ".." or an absolute path are refused (zip-slip), so nothing here could
 * ever be turned into a file path by a caller.
 */
final class ZipInspector
{
    /** Default cap for one entry read on demand (200 KB). */
    public const DEFAULT_MAX_ENTRY_BYTES = 204800;

    /** Entries listed at most; a zip with more is cut off. */
    public const MAX_ENTRIES = 500;

    private const PARENT_SEGMENT = '..';
    private const DRIVE_PATTERN = '/^[A-Za-z]:/';
    private const UNSAFE_CHARS = '/[\x00-\x1F\x7F\\\\]/';

    public function __construct(private readonly AttachmentTypes $types)
    {
    }

    /**
     * Names and uncompressed sizes of the safe file entries. Unsafe names are left out of the list.
     *
     * @return list<array{name: string, size: int}>
     *
     * @throws InvalidAttachment when the file is not a readable zip
     */
    public function list(string $path): array
    {
        $zip = $this->open($path);
        $entries = [];

        try {
            $total = min($zip->numFiles, self::MAX_ENTRIES);
            for ($index = 0; $index < $total; $index++) {
                $stat = $zip->statIndex($index);
                if ($stat !== false && ! str_ends_with($stat['name'], '/') && $this->isSafeName($stat['name'])) {
                    $entries[] = ['name' => $stat['name'], 'size' => (int) $stat['size']];
                }
            }
        } finally {
            $zip->close();
        }

        return $entries;
    }

    /**
     * Content of one text entry, never more than $maxBytes (a declared size above it is refused, and the read
     * itself is capped too, so a lying size cannot exhaust memory).
     *
     * @throws InvalidAttachment unsafe name, not a text entry, not found, too large or unreadable
     */
    public function readEntry(string $path, string $entry, int $maxBytes = self::DEFAULT_MAX_ENTRY_BYTES): string
    {
        if (! $this->isSafeName($entry)) {
            throw new InvalidAttachment(InvalidAttachment::UNSAFE_ENTRY);
        }
        if ($this->types->kindFor($entry) !== AttachmentKind::Text) {
            throw new InvalidAttachment(InvalidAttachment::ENTRY_NOT_TEXT);
        }

        $zip = $this->open($path);

        try {
            $stat = $zip->statName($entry);
            if ($stat === false) {
                throw new InvalidAttachment(InvalidAttachment::NOT_FOUND);
            }
            if ($stat['size'] > $maxBytes) {
                throw new InvalidAttachment(InvalidAttachment::TOO_LARGE, ['size' => $stat['size'], 'limit' => $maxBytes]);
            }

            return $this->readCapped($zip, $entry, $maxBytes);
        } finally {
            $zip->close();
        }
    }

    /** False for ".." anywhere, absolute names, drive letters, backslashes and control characters. */
    public function isSafeName(string $name): bool
    {
        return $name !== ''
            && ! str_contains($name, self::PARENT_SEGMENT)
            && ! str_starts_with($name, '/')
            && preg_match(self::DRIVE_PATTERN, $name) !== 1
            && preg_match(self::UNSAFE_CHARS, $name) !== 1;
    }

    private function readCapped(ZipArchive $zip, string $entry, int $maxBytes): string
    {
        $stream = $zip->getStream($entry);
        if ($stream === false) {
            throw new InvalidAttachment(InvalidAttachment::UNREADABLE);
        }

        $data = (string) stream_get_contents($stream, $maxBytes + 1);
        fclose($stream);

        if (strlen($data) > $maxBytes) {
            throw new InvalidAttachment(InvalidAttachment::TOO_LARGE, ['size' => strlen($data), 'limit' => $maxBytes]);
        }
        if (str_contains($data, "\0")) {
            throw new InvalidAttachment(InvalidAttachment::ENTRY_NOT_TEXT);
        }

        return mb_scrub($data);
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidAttachment(InvalidAttachment::UNREADABLE);
        }

        return $zip;
    }
}
