<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

use finfo;
use MinePilot\Attachments\Exceptions\InvalidAttachment;

/** Type, size, count and content checks for one attachment. Reads only config and the file it is given. */
final class AttachmentValidator
{
    /** Several times the per-message limit may sit on disk for one conversation before uploads are refused. */
    private const STORED_COUNT_FACTOR = 5;

    public function __construct(private readonly AttachmentTypes $types)
    {
    }

    /** @throws InvalidAttachment */
    public function kindOrFail(string $name): AttachmentKind
    {
        return $this->types->kindFor($name) ?? throw new InvalidAttachment(InvalidAttachment::UNSUPPORTED_TYPE);
    }

    /** @throws InvalidAttachment */
    public function assertSize(int $size): void
    {
        $limit = (int) config('minepilot.max_attachment_bytes');
        if ($size > $limit) {
            throw new InvalidAttachment(InvalidAttachment::TOO_LARGE, ['size' => $size, 'limit' => $limit]);
        }
    }

    /** @throws InvalidAttachment when the conversation already holds too many stored attachments */
    public function assertRoom(int $storedCount): void
    {
        $limit = (int) config('minepilot.max_attachments_per_message');
        if ($storedCount >= $limit * self::STORED_COUNT_FACTOR) {
            throw new InvalidAttachment(InvalidAttachment::TOO_MANY, ['limit' => $limit]);
        }
    }

    /** @throws InvalidAttachment when the user's stored attachments plus this one exceed the byte quota */
    public function assertQuota(int $storedBytes, int $incoming): void
    {
        $limit = (int) config('minepilot.max_attachment_total_bytes');
        if ($storedBytes + $incoming > $limit) {
            throw new InvalidAttachment(InvalidAttachment::QUOTA_EXCEEDED, ['limit' => $limit]);
        }
    }

    /** @throws InvalidAttachment when more files than allowed come in one message */
    public function assertBatch(int $count): void
    {
        $limit = (int) config('minepilot.max_attachments_per_message');
        if ($count > $limit) {
            throw new InvalidAttachment(InvalidAttachment::TOO_MANY, ['limit' => $limit]);
        }
    }

    /** Sniffs the real content type (never trusts the client's header or extension). */
    public function sniff(string $path): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        return $mime === false ? '' : $mime;
    }

    /** @throws InvalidAttachment */
    public function assertContent(AttachmentKind $kind, string $name, string $mime, string $contents): void
    {
        if (! $this->types->mimeMatches($kind, $name, $mime)) {
            throw new InvalidAttachment(InvalidAttachment::MIME_MISMATCH);
        }

        // A binary file renamed to .txt must not become "text".
        if ($kind === AttachmentKind::Text && str_contains($contents, "\0")) {
            throw new InvalidAttachment(InvalidAttachment::MIME_MISMATCH);
        }
    }
}
