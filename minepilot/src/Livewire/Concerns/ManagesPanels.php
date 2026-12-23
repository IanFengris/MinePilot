<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire\Concerns;

use MinePilot\Exceptions\MinePilotException;
use MinePilot\Server\Dto\FileEntry;

/** Open/closed state of the dashboard and the three dialogs, and the data a dialog needs while it is open. */
trait ManagesPanels
{
    public function toggleDashboard(): void
    {
        $this->dashboardOpen = ! $this->dashboardOpen;
    }

    public function showSummary(): void
    {
        $this->summaryOpen = true;
    }

    public function showPreview(): void
    {
        $this->previewOpen = true;
    }

    public function openPicker(): void
    {
        $this->pickerPath = '';
        $this->pickerOpen = true;
    }

    public function browse(string $path): void
    {
        // Validated by ServerFileBrowser on every listing.
        $this->pickerPath = $path;
    }

    public function closeDialogs(): void
    {
        $this->summaryOpen = false;
        $this->previewOpen = false;
        $this->pickerOpen = false;
    }

    /** @return list<array{name: string, kind: string, text?: string, note?: string}> */
    private function previewItems(): array
    {
        $items = [];
        if ($this->previewOpen) {
            $this->guard(function ($user, $server) use (&$items): void {
                $items = $this->chat->previewSharedData($user, $server, $this->uploadIds);
            });
        }

        return $items;
    }

    /** @return list<FileEntry>|null null when the folder cannot be listed */
    private function pickerEntries(): ?array
    {
        if (! $this->pickerOpen) {
            return [];
        }

        try {
            return $this->files->entries($this->context->user(), $this->context->server($this->serverId), $this->pickerPath);
        } catch (MinePilotException) {
            return null; // The dialog says so; a notification on every render would repeat itself.
        }
    }
}
