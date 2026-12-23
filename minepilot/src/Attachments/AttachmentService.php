<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

use App\Models\Server;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use MinePilot\Access\AccessGuard;
use MinePilot\Access\PathGuard;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Attachments\Dto\Attachment;
use MinePilot\Attachments\Dto\AttachmentContent;
use MinePilot\Attachments\Dto\StoredAttachment;
use MinePilot\Attachments\Exceptions\InvalidAttachment;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\ReadGrant;
use MinePilot\Security\SecretRedactor;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Support\Clock;

/**
 * Chat attachments (R17): upload, "pick from server files", building what the model gets and the preview of it.
 * Every lookup is scoped by user id AND server id, so an attachment id of someone else is simply unknown.
 */
final class AttachmentService
{
    private const MAX_NAME_LENGTH = 120;
    private const CONTROL_CHARS = '/[\x00-\x1F\x7F]/';
    private const TEXT_MIME = 'text/plain';

    public function __construct(
        private readonly AttachmentStore $store,
        private readonly AttachmentValidator $validator,
        private readonly AttachmentContentBuilder $builder,
        private readonly AccessGuard $access,
        private readonly PathGuard $paths,
        private readonly ServerGateway $gateway,
        private readonly ConversationStore $conversations,
        private readonly Clock $clock,
        private readonly SecretRedactor $redactor,
    ) {
    }

    /**
     * Validates type, size, count and the sniffed MIME type, then stores the upload.
     *
     * @throws InvalidAttachment
     */
    public function store(User $user, Server $server, UploadedFile $file): Attachment
    {
        $realPath = $file->getRealPath();
        if (! $file->isValid() || $realPath === false) {
            throw new InvalidAttachment(InvalidAttachment::UPLOAD_FAILED);
        }

        $name = $this->cleanName($file->getClientOriginalName());
        $kind = $this->validator->kindOrFail($name);
        $this->validator->assertSize((int) $file->getSize());
        $this->validator->assertRoom($this->store->count($user->id, $server->id));
        $this->validator->assertQuota($this->store->bytesForUser($user->id), (int) $file->getSize());

        $mime = $this->validator->sniff($realPath);
        $contents = (string) file_get_contents($realPath);
        $this->validator->assertContent($kind, $name, $mime, $contents);

        return $this->store->put($user->id, $server->id, $kind, $name, $mime, $contents);
    }

    /**
     * The user picked a file from the server. Needs file_read and a path that is not denied. The pick itself
     * counts as a read grant for that path, so the AI may read it again later in this conversation.
     *
     * @throws InvalidAttachment|\MinePilot\Exceptions\MinePilotException
     */
    public function attachServerFile(User $user, Server $server, string $path): Attachment
    {
        $path = $this->paths->normalize($path);
        $this->access->assertCanRead($user, $server, $path);

        $name = basename($path);
        if ($this->validator->kindOrFail($name) !== AttachmentKind::Text) {
            throw new InvalidAttachment(InvalidAttachment::UNSUPPORTED_TYPE);
        }
        $this->validator->assertRoom($this->store->count($user->id, $server->id));

        // Only the text the AI may see is copied: redacted before it touches the panel disk, and subject to the same TTL.
        $contents = $this->redactor->redactFile($path, $this->gateway->readFile($server, $path));
        $this->validator->assertSize(strlen($contents));
        $this->validator->assertQuota($this->store->bytesForUser($user->id), strlen($contents));

        $grantedAt = $this->pickGrantTime($user, $server, $path);
        $attachment = $this->store->put($user->id, $server->id, AttachmentKind::Text, $name, self::TEXT_MIME, $contents, $path, $grantedAt);
        if ($grantedAt !== null) {
            $this->grantRead($user, $server, $path, CarbonImmutable::parse($grantedAt));
        }

        return $attachment;
    }

    /**
     * What the model gets for these attachment ids (own attachments of this server only).
     *
     * @param  list<string>  $attachmentIds
     * @param  int|null  $limit  textLimit() of everything in the same request; null = these ids are all of it
     * @return list<AttachmentContent>
     *
     * @throws InvalidAttachment unknown or foreign id, or too many
     */
    public function forMessage(User $user, Server $server, array $attachmentIds, ?ModelInfo $model = null, ?int $limit = null): array
    {
        $ids = array_values(array_unique($attachmentIds));
        $this->validator->assertBatch(count($ids));
        $limit ??= $this->textLimit($user->id, $server->id, $ids, $model);

        $contents = [];
        foreach ($ids as $id) {
            $stored = $this->store->find($user->id, $server->id, $id) ?? throw new InvalidAttachment(InvalidAttachment::NOT_FOUND);
            $contents[] = $this->builder->build($stored, $model, $limit);
        }

        return $contents;
    }

    /**
     * Most bytes of text one attachment may send. All attachments of a request share about a quarter of the model's
     * window (about 4 bytes per token); what small ones leave over goes to the big ones.
     *
     * @param  list<string>  $attachmentIds  every attachment of the request
     */
    public function textLimit(int $userId, int $serverId, array $attachmentIds, ?ModelInfo $model): int
    {
        $limit = (int) config('minepilot.attachment_text_max_bytes');
        if ($model === null) {
            return $limit;
        }

        $sizes = $this->wantedBytes($userId, $serverId, $attachmentIds);
        sort($sizes);
        $room = $model->contextWindow;
        foreach ($sizes as $index => $size) {
            $share = intdiv($room, count($sizes) - $index);
            if ($size > $share) {
                return min($limit, $share);
            }
            $room -= $size;
        }

        return min($limit, $model->contextWindow);
    }

    /**
     * The ids that still belong to a stored attachment (old ones are pruned).
     *
     * @param  list<string>  $attachmentIds
     * @return list<string>
     */
    public function existing(int $userId, int $serverId, array $attachmentIds): array
    {
        return array_values(array_filter($attachmentIds, fn (string $id): bool => $this->store->find($userId, $serverId, $id) !== null));
    }

    /**
     * Rough tokens these attachments add to a request, for the context meter.
     *
     * @param  list<string>  $attachmentIds
     */
    public function estimateTokens(int $userId, int $serverId, array $attachmentIds): int
    {
        return intdiv(array_sum($this->wantedBytes($userId, $serverId, $attachmentIds)), 4);
    }

    /**
     * @param  list<string>  $attachmentIds
     * @return list<int>
     */
    private function wantedBytes(int $userId, int $serverId, array $attachmentIds): array
    {
        $sizes = [];
        foreach (array_unique($attachmentIds) as $id) {
            $stored = $this->store->find($userId, $serverId, $id);
            if ($stored !== null) {
                $sizes[] = $this->builder->wantedBytes($stored);
            }
        }

        return $sizes;
    }

    /**
     * Exactly what the next request will contain from attachments: those of the messages not yet summarized,
     * then those waiting in the composer. Attachments that no longer exist are left out.
     *
     * @param  list<string>  $pendingIds  attached but not sent yet
     * @return list<array{name: string, kind: string, text?: string, note?: string}>
     */
    public function previewShared(ConversationState $state, ?ModelInfo $model = null, array $pendingIds = []): array
    {
        $ids = [];
        foreach (array_slice($state->messages, $state->summarizedUntil) as $message) {
            array_push($ids, ...$message->attachmentIds);
        }

        $ids = array_values(array_unique([...$ids, ...$pendingIds]));
        $limit = $this->textLimit($state->userId, $state->serverId, $ids, $model);
        $preview = [];
        foreach ($ids as $id) {
            $stored = $this->store->find($state->userId, $state->serverId, $id);
            if ($stored !== null) {
                $preview[] = $this->builder->preview($stored, $model, $limit);
            }
        }

        return $preview;
    }

    /**
     * Drops an attachment that was not sent (e.g. a secret file picked by mistake), together with the read grant
     * its pick added. Own directory only; attachments of sent messages stay.
     */
    public function remove(User $user, Server $server, string $attachmentId): void
    {
        $stored = $this->store->find($user->id, $server->id, $attachmentId);
        if ($stored === null || $this->isSent($user, $server, $attachmentId)) {
            return;
        }

        $this->store->delete($user->id, $server->id, $attachmentId);
        $this->revokePickGrant($user, $server, $stored);
    }

    /** Called when the conversation is deleted (new conversation). Frees the count and byte quota of that server. */
    public function deleteForConversation(int $userId, int $serverId): void
    {
        $this->store->deleteAll($userId, $serverId);
    }

    /** Logout: everything of the user, found by directory and not by the cache index. */
    public function deleteForUser(int $userId): void
    {
        $this->store->deleteAllForUser($userId);
    }

    /** The time under which this pick grants read access; null when the user had granted the path already. */
    private function pickGrantTime(User $user, Server $server, string $path): ?string
    {
        foreach ($this->store->all($user->id, $server->id) as $other) {
            if ($other->sourcePath === $path && $other->grantedAt !== null) {
                return $other->grantedAt; // picked twice: the grant belongs to both picks
            }
        }
        $state = $this->conversations->get($user->id, $server->id);

        return $state === null || $state->hasReadGrant($path) ? null : $this->clock->now()->toIso8601String();
    }

    private function grantRead(User $user, Server $server, string $path, CarbonImmutable $at): void
    {
        $this->conversations->updateIfExists($user->id, $server->id, static function (ConversationState $state) use ($path, $at): void {
            if (! $state->hasReadGrant($path)) {
                $state->readGrants[] = new ReadGrant([$path], $at);
            }
        });
    }

    private function revokePickGrant(User $user, Server $server, StoredAttachment $removed): void
    {
        if ($removed->grantedAt === null) {
            return;
        }
        foreach ($this->store->all($user->id, $server->id) as $other) {
            if ($other->sourcePath === $removed->sourcePath) {
                return;
            }
        }

        $this->conversations->updateIfExists($user->id, $server->id, static function (ConversationState $state) use ($removed): void {
            $state->readGrants = array_values(array_filter(
                $state->readGrants,
                static fn (ReadGrant $grant): bool => $grant->paths !== [$removed->sourcePath]
                    || $grant->grantedAt->toIso8601String() !== $removed->grantedAt,
            ));
        });
    }

    private function isSent(User $user, Server $server, string $attachmentId): bool
    {
        foreach ($this->conversations->get($user->id, $server->id)->messages ?? [] as $message) {
            if (in_array($attachmentId, $message->attachmentIds, true)) {
                return true;
            }
        }

        return false;
    }

    private function cleanName(string $clientName): string
    {
        $name = basename(str_replace('\\', '/', $clientName));
        $name = (string) preg_replace(self::CONTROL_CHARS, '', $name);

        return mb_substr($name, 0, self::MAX_NAME_LENGTH);
    }
}
