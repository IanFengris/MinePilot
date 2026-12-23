<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation\Context;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Agents\DelegationPolicy;
use MinePilot\Conversation\Compactor;
use MinePilot\Conversation\ConversationState;
use MinePilot\Detection\Dto\DetectedServer;
use MinePilot\Detection\MinecraftDetector;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\Edition;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\PromptLibrary;

/**
 * Assembles the system prompt: main.md + mode prompt + delegation (main only) + software prompt + security_rules.md + the structured
 * state block + the server summary (+ the compaction summary, main only), then redacts the whole text. Prompts come from resources/prompts only.
 */
final class SystemPromptBuilder
{
    /**
     * Any file path the detector's "may read files" flag is asked about (decision 29: a content folder).
     * Only decides whether file-derived facts, such as the version, may be shown.
     */
    private const READ_PROBE_PATH = 'plugins';

    public function __construct(
        private readonly PromptLibrary $prompts,
        private readonly StateBlock $state,
        private readonly ServerFacts $facts,
        private readonly MinecraftDetector $detector,
        private readonly AccessGuard $access,
        private readonly SecretRedactor $redactor,
        private readonly DelegationPolicy $delegation,
    ) {
    }

    public function build(ConversationState $state, Server $server, User $user, AgentRole $role): string
    {
        $detected = $this->detect($server, $user);

        $parts = [
            $this->prompts->get('main'),
            $this->prompts->get($this->modePrompt($state->mode, $role)),
            $this->prompts->get('software/'.$detected->software->promptName()),
            $this->prompts->get('security_rules'),
            $this->state->build($state),
            $this->facts->build($server, $detected),
        ];
        // The summary is derived from untrusted text, so it is quoted as data here, never sent as a user message.
        if ($role === AgentRole::Main && $state->summary !== null && $state->summary !== '') {
            $parts[] = __('minepilot::chat.context.summary', [
                'summary' => Compactor::summaryAsData($this->redactor->redactText($state->summary)),
            ]);
        }
        // Only the main agent may delegate; '' for every other role.
        $delegation = $this->delegation->instruction($role);
        if ($delegation !== '') {
            array_splice($parts, 2, 0, [$delegation]);
        }

        return $this->redactor->redactText(implode("\n\n", $parts));
    }

    private function modePrompt(ChatMode $mode, AgentRole $role): string
    {
        if ($role === AgentRole::Subagent) {
            return 'subagent_mode';
        }

        return $mode === ChatMode::Agent ? 'agent_mode' : 'ask_mode';
    }

    /** A server the detector cannot read must not stop the chat: it is treated as unknown software. */
    private function detect(Server $server, User $user): DetectedServer
    {
        try {
            return $this->detector->detect($server, $this->access->canRead($user, $server, self::READ_PROBE_PATH));
        } catch (MinePilotException) {
            return new DetectedServer(ServerSoftware::Unknown, Edition::Java);
        }
    }
}
