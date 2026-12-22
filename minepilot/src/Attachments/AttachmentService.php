<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

use App\Models\Server;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use MinePilot\Access\AccessGuard;
use MinePilot\Access\PathGuard;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Attachments\Dto\Attachment;
use MinePilot\Attachments\Dto\AttachmentContent;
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

        $attachment = $this->store->put($user->id, $server->id, AttachmentKind::Text, $name, self::TEXT_MIME, $contents, $path);
        $this->grantRead($user, $server, $path);

        return $attachment;
    }

    /**
     * What the model gets for these attachment ids (own attachments of this server only).
     *
     * @param  list<string>  $attachmentIds
     * @return list<AttachmentContent>
     *
     * @throws InvalidAttachment unknown or foreign id, or too many
     */
    public function forMessage(User $user, Server $server, array $attachmentIds, ?ModelInfo $model = null): array
    {
        $ids = array_values(array_unique($attachmentIds));
        $this->validator->assertBatch(count($ids));

        $contents = [];
        foreach ($ids as $id) {
            $stored = $this->store->find($user->id, $server->id, $id) ?? throw new InvalidAttachment(InvalidAttachment::NOT_FOUND);
            $contents[] = $this->builder->build($stored, $model);
        }

        return $contents;
    }

    /**
     * Exactly what the next request will contain from attachments: those of the messages not yet summarized.
     * Attachments that no longer exist are left out.
     *
     * @return list<array{name: string, kind: string, text?: string, note?: string}>
     */
    public function previewShared(ConversationState $state, ?ModelInfo $model = null): array
    {
        $preview = [];
        foreach (array_slice($state->messages, $state->summarizedUntil) as $message) {
            foreach ($message->attachmentIds as $id) {
                $stored = $this->store->find($state->userId, $state->serverId, $id);
                if ($stored !== null) {
                    $preview[] = $this->builder->preview($stored, $model);
                }
            }
        }

        return $preview;
    }

    /** Drops one not-yet-wanted attachment (e.g. a secret file picked by mistake). Own directory only. */
    public function remove(User $user, Server $server, string $attachmentId): void
    {
        $this->store->delete($user->id, $server->id, $attachmentId);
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

    private function grantRead(User $user, Server $server, string $path): void
    {
        $this->conversations->updateIfExists($user->id, $server->id, function (ConversationState $state) use ($path): void {
            if (! $state->hasReadGrant($path)) {
                $state->readGrants[] = new ReadGrant([$path], $this->clock->now());
            }
        });
    }

    private function cleanName(string $clientName): string
    {
        $name = basename(str_replace('\\', '/', $clientName));
        $name = (string) preg_replace(self::CONTROL_CHARS, '', $name);

        return mb_substr($name, 0, self::MAX_NAME_LENGTH);
    }
}
