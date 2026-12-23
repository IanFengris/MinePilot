<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use MinePilot\Agents\ModelResolver;
use MinePilot\Agents\ProviderSource;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Attachments\Dto\Attachment;
use MinePilot\Conversation\ConversationStore;

/**
 * The attachment actions of the chat : "pick from server files", "Preview shared data"
 * and removing one from the composer. The work itself (type checks, redaction, what is sent) is done by AttachmentService (MC-23);
 * this class only supplies the model, so the preview says correctly whether images are sent.
 */
final class AttachmentActions
{
    public function __construct(
        private readonly AttachmentService $attachments,
        private readonly ConversationStore $store,
        private readonly ProviderSource $providers,
        private readonly ModelResolver $models,
    ) {
    }

    public function attachServerFile(User $user, Server $server, string $path): Attachment
    {
        return $this->attachments->attachServerFile($user, $server, $path);
    }

    public function remove(User $user, Server $server, string $attachmentId): void
    {
        $this->attachments->remove($user, $server, $attachmentId);
    }

    /**
     * @param  list<string>  $pendingIds  attached but not sent yet
     * @return list<array{name: string, kind: string, text?: string, note?: string}>
     */
    public function preview(User $user, Server $server, array $pendingIds = []): array
    {
        $state = $this->store->getOrCreate($user->id, $server->id);
        $connection = $this->providers->connectionFor($user);
        $model = $connection === null ? null : $this->models->resolve($state, $connection);

        return $this->attachments->previewShared($state, $model, $pendingIds);
    }
}
