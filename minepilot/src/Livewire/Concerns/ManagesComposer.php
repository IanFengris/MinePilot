<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire\Concerns;

use App\Models\Server;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

/** Sending a message and collecting its attachments (ids of uploads and picked server files). */
trait ManagesComposer
{
    private const MAX_NAME_LENGTH = 120;
    private const MAX_SHOWN_ERRORS = 5;

    public function send(): void
    {
        $this->guard(function (User $user, Server $server): void {
            $this->chat->sendMessage($user, $server, $this->draft, $this->uploadIds);
            $this->reset('draft', 'uploadIds', 'uploadNames');
        });
    }

    /**
     * Called by the upload script. The ids are only a wish list: ChatService accepts nothing that is not
     * an attachment of this user and server.
     *
     * @param  array<mixed>  $attachments  list of {id, name}
     */
    public function registerUploads(array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $id = is_array($attachment) ? ($attachment['id'] ?? null) : null;
            if (is_string($id) && Str::isUuid($id)) {
                $this->addUpload($id, (string) ($attachment['name'] ?? $id));
            }
        }
    }

    /** @param array<mixed> $errors messages answered by the upload endpoint */
    public function reportUploadErrors(array $errors): void
    {
        $lines = array_slice(array_filter($errors, 'is_string'), 0, self::MAX_SHOWN_ERRORS);

        Notification::make()
            ->danger()
            ->title(__('minepilot::assistant.notifications.uploads_failed'))
            // SECURITY: file names are user text and notification bodies allow HTML.
            ->body(implode('<br>', array_map(static fn (string $line): string => e($line), $lines)))
            ->send();
    }

    public function removeUpload(string $id): void
    {
        $this->uploadIds = array_values(array_diff($this->uploadIds, [$id]));
        unset($this->uploadNames[$id]);
    }

    public function pickFile(string $path): void
    {
        $picked = $this->guard(function (User $user, Server $server) use ($path): void {
            $attachment = $this->chat->attachServerFile($user, $server, $path);
            $this->addUpload($attachment->id, $attachment->name);
        });
        if ($picked) {
            $this->pickerOpen = false;
        }
    }

    private function addUpload(string $id, string $name): void
    {
        $limit = (int) config('minepilot.max_attachments_per_message');
        if (in_array($id, $this->uploadIds, true) || count($this->uploadIds) >= $limit) {
            return;
        }
        $this->uploadIds[] = $id;
        $this->uploadNames[$id] = mb_substr($name, 0, self::MAX_NAME_LENGTH);
    }
}
