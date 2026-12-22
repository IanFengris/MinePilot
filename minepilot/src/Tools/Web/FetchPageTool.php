<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Web;

use MinePilot\Ai\Dto\Citation;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Security\UntrustedContent;
use MinePilot\Tools\Contracts\Tool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Web\PageFetcher;

/**
 * `fetch_page {url}`: downloads a public web page through SafeHttp and returns its text as UNTRUSTED
 * data with the source URL for citation. Never mutates the server and never follows page instructions.
 */
final class FetchPageTool implements Tool
{
    public const NAME = 'fetch_page';

    public function __construct(
        private readonly PageFetcher $fetcher,
        private readonly WebActivityRecorder $recorder,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::web.tools.fetch_page.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'url' => ['type' => 'string', 'description' => __('minepilot::web.tools.fetch_page.url')],
            ],
            'required' => ['url'],
            'additionalProperties' => false,
        ];
    }

    public function isAvailable(ChatMode $mode, AgentRole $role): bool
    {
        return $this->recorder->isAvailableTo($role);
    }

    public function run(ToolContext $context, array $arguments): ToolResult
    {
        $url = trim((string) ($arguments['url'] ?? ''));
        if ($url === '') {
            return new ToolResult(__('minepilot::web.errors.missing_url'), true);
        }

        $title = __('minepilot::web.activity.fetch', ['url' => $url]);
        try {
            $page = $this->fetcher->fetch($url);
        } catch (MinePilotException $e) {
            $this->recorder->record($context, $title, $url, $e->userMessage(), ActivityStatus::Failed);

            return new ToolResult($e->userMessage(), true);
        }

        $label = $page->title !== '' ? $page->title : $page->url;
        $this->recorder->record($context, $title, $url, $label, ActivityStatus::Completed, [new Citation($label, $page->url)]);

        $text = UntrustedContent::wrap($page->url, $page->text);
        $note = $page->truncated ? "\n".__('minepilot::web.truncated') : '';

        return new ToolResult(__('minepilot::web.cite_hint')."\n".__('minepilot::web.page_header', ['title' => $label, 'url' => $page->url])."\n".$text.$note);
    }
}
