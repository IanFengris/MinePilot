<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire\Concerns;

use App\Models\Server;
use App\Models\User;
use Closure;
use Filament\Notifications\Notification;
use MinePilot\Exceptions\MinePilotException;

/** The one error boundary of the chat actions: domain errors become a danger notification. */
trait GuardsActions
{
    /** @param Closure(User, Server): void $action */
    private function guard(Closure $action): bool
    {
        try {
            $action($this->context->user(), $this->context->server($this->serverId));

            return true;
        } catch (MinePilotException $e) {
            Notification::make()->danger()->title($e->userMessage())->send();

            return false;
        }
    }
}
