<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Conversation\ConversationState;

/** Builds all state-based dashboard sections in one call. The Blade component resolves it with @inject. */
final class ActivityDashboard
{
    public function __construct(
        private readonly ActivityTree $tree,
        private readonly ActivityTimeline $timeline,
        private readonly DecisionsSummary $decisions,
        private readonly FilesAccessed $files,
        private readonly TokenUsageSummary $usage,
    ) {
    }

    public function build(ConversationState $state): ActivityView
    {
        return new ActivityView(
            $this->tree->build($state),
            $this->timeline->build($state),
            $this->decisions->build($state),
            $this->files->build($state),
            $this->usage->build($state),
        );
    }
}
