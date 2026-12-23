<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

use MinePilot\Ai\Dto\ImagePart;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Attachments\Dto\AttachmentContent;
use MinePilot\Attachments\Dto\StoredAttachment;
use MinePilot\Security\SecretRedactor;

/**
 * Turns a stored attachment into what the model gets: redacted, truncated text, a zip listing (names and sizes
 * only), or an image when the model can see images. The preview is built by the same code, so it shows exactly
 * what is sent.
 */
final class AttachmentContentBuilder
{
    /** Rough length of one line of a zip listing. */
    private const ZIP_LINE_BYTES = 60;

    public function __construct(
        private readonly AttachmentStore $store,
        private readonly ZipInspector $zips,
        private readonly SecretRedactor $redactor,
    ) {
    }

    /** Bytes of text this attachment asks for, without opening it. */
    public function wantedBytes(StoredAttachment $stored): int
    {
        $wanted = match ($stored->attachment->kind) {
            AttachmentKind::Text => $stored->attachment->size,
            // A listing holds the names only.
            AttachmentKind::Zip => min($stored->attachment->size, self::ZIP_LINE_BYTES * (int) config('minepilot.zip_max_entries')),
            AttachmentKind::Image => 0,
        };

        return min($wanted, (int) config('minepilot.attachment_text_max_bytes'));
    }

    /** @param int $limit most bytes of text, see AttachmentService::textLimit() */
    public function build(StoredAttachment $stored, ?ModelInfo $model, int $limit): AttachmentContent
    {
        $attachment = $stored->attachment;

        return match ($attachment->kind) {
            AttachmentKind::Text => new AttachmentContent(
                $attachment->id,
                $attachment->name,
                $attachment->kind,
                text: $this->textOf($stored, $limit),
            ),
            AttachmentKind::Zip => new AttachmentContent(
                $attachment->id,
                $attachment->name,
                $attachment->kind,
                text: $this->cut($this->zipListing($stored), $limit),
            ),
            AttachmentKind::Image => $this->imageContent($stored, $model),
        };
    }

    /**
     * What will be sent, for the "Preview shared data" panel. Images are not loaded; only whether they are sent.
     *
     * @return array{name: string, kind: string, text?: string, note?: string}
     */
    public function preview(StoredAttachment $stored, ?ModelInfo $model, int $limit): array
    {
        $attachment = $stored->attachment;
        if ($attachment->kind === AttachmentKind::Image) {
            $sent = $model !== null && $model->supportsImages;

            return [
                'name' => $attachment->name,
                'kind' => $attachment->kind->value,
                'note' => __($sent ? 'minepilot::attachments.notes.image_sent' : 'minepilot::attachments.notes.image_skipped'),
            ];
        }

        $content = $this->build($stored, $model, $limit);

        return ['name' => $content->name, 'kind' => $content->kind->value, 'text' => (string) $content->text];
    }

    /** Redacted FIRST, then cut, so a secret is never cut in half and left readable. */
    private function textOf(StoredAttachment $stored, int $limit): string
    {
        $raw = mb_scrub($this->store->contents($stored));
        $name = $stored->sourcePath ?? $stored->attachment->name;
        $redacted = $this->redactor->redactFile($name, $raw);

        if (strlen($redacted) > $limit && preg_match('/\.log\b/i', $name) === 1) { // the newest lines are at the end
            return __('minepilot::attachments.notes.truncated_start', ['limit' => $limit])."\n".mb_strcut($redacted, -$limit);
        }

        return $this->cut($redacted, $limit);
    }

    private function cut(string $text, int $limit): string
    {
        return strlen($text) <= $limit ? $text : mb_strcut($text, 0, $limit)."\n".__('minepilot::attachments.notes.truncated', ['limit' => $limit]);
    }

    private function zipListing(StoredAttachment $stored): string
    {
        $lines = [__('minepilot::attachments.notes.zip_header')];
        foreach ($this->store->withDecryptedFile($stored, $this->zips->list(...)) as $entry) {
            $lines[] = $entry['name'].' ('.$entry['size'].' B)';
        }

        return $this->redactor->redactText(implode("\n", $lines));
    }

    private function imageContent(StoredAttachment $stored, ?ModelInfo $model): AttachmentContent
    {
        $attachment = $stored->attachment;
        if ($model === null || ! $model->supportsImages) {
            return new AttachmentContent(
                $attachment->id,
                $attachment->name,
                $attachment->kind,
                skipped: true,
                note: __('minepilot::attachments.notes.image_skipped'),
            );
        }

        $image = new ImagePart($attachment->mime, base64_encode($this->store->contents($stored)));

        return new AttachmentContent($attachment->id, $attachment->name, $attachment->kind, image: $image);
    }
}
