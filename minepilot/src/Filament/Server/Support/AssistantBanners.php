<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use App\Models\Server;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Filament\App\Pages\AiConnections;
use MinePilot\Jobs\QueueConfigCheck;
use Throwable;

/** Builds the notices above the chat: missing AI connection, old Wings, queue setup, blocked page. */
final class AssistantBanners
{
    private const APP_PANEL = 'app';

    public function __construct(private readonly WingsVersion $wings, private readonly QueueConfigCheck $queue)
    {
    }

    /** @return list<Banner> */
    public function forServer(Server $server, bool $hasConnection, bool $isAdmin): array
    {
        $banners = [];
        if (! $hasConnection) {
            $banners[] = new Banner(
                Banner::LEVEL_WARNING,
                __('minepilot::assistant.banners.no_connection'),
                __('minepilot::assistant.banners.open_connections'),
                $this->connectionsUrl(),
            );
        }

        $version = $this->wings->outdated($server);
        if ($version !== null) {
            $banners[] = new Banner(Banner::LEVEL_WARNING, __('minepilot::assistant.banners.wings_old', [
                'version' => $version,
                'recommended' => (string) config('minepilot.recommended_wings_version'),
            ]));
        }

        // A technical hint only an administrator can act on.
        $queueWarning = $isAdmin ? $this->queue->warning() : null;
        if ($queueWarning !== null) {
            $banners[] = new Banner(Banner::LEVEL_DANGER, $queueWarning);
        }

        return $banners;
    }

    /** The page cannot be used at all (unsupported server, missing permission). */
    public function blocked(MinePilotException $reason): Banner
    {
        return new Banner(Banner::LEVEL_DANGER, $reason->userMessage());
    }

    private function connectionsUrl(): ?string
    {
        try {
            return AiConnections::getUrl(panel: self::APP_PANEL);
        } catch (Throwable) {
            return null; // Without a registered app panel (tests) the banner simply has no link.
        }
    }
}
