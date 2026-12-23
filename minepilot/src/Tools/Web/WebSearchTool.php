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
use MinePilot\Web\SearchHit;
use MinePilot\Web\TrustedUrls;
use MinePilot\Web\WebSearchService;

/**
 * `web_search {query}`: searches the web through SearXNG and returns titles, links and snippets as
 * UNTRUSTED text. Without SearXNG it only tells the AI to use the provider's native search.
 * Never mutates the server; what it returns can never approve or authorize anything.
 */
final class WebSearchTool implements Tool
{
    public const NAME = 'web_search';

    public function __construct(
        private readonly WebSearchService $search,
        private readonly WebActivityRecorder $recorder,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::web.tools.web_search.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => __('minepilot::web.tools.web_search.query')],
            ],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    public function isAvailable(ChatMode $mode, AgentRole $role): bool
    {
        return $this->recorder->isAvailableTo($role);
    }

    public function run(ToolContext $context, array $arguments): ToolResult
    {
        $query = trim((string) ($arguments['query'] ?? ''));
        if ($query === '') {
            return new ToolResult(__('minepilot::web.errors.missing_query'), true);
        }
        if (! $this->search->isConfigured()) {
            return new ToolResult(__('minepilot::web.native_search_hint'));
        }

        $title = __('minepilot::web.activity.search', ['query' => $query]);
        try {
            $hits = $this->search->search($query);
        } catch (MinePilotException $e) {
            $this->recorder->record($context, $title, $query, $e->userMessage(), ActivityStatus::Failed);

            return new ToolResult($e->userMessage(), true);
        }
        // SECURITY: a hit that only repeats an address from the query must not make that address trusted.
        $citations = array_values(array_map(
            static fn (SearchHit $h): Citation => new Citation($h->title, $h->url),
            array_filter($hits, static fn (SearchHit $h): bool => ! TrustedUrls::isEcho($query, $h->url)),
        ));
        $this->recorder->record($context, $title, $query, __('minepilot::web.activity.results', ['count' => count($hits)]), ActivityStatus::Completed, $citations, true);

        return new ToolResult(__('minepilot::web.cite_hint')."\n".UntrustedContent::wrap('web_search: '.$query, $this->format($hits)));
    }

    /** @param list<SearchHit> $hits */
    private function format(array $hits): string
    {
        if ($hits === []) {
            return __('minepilot::web.no_results');
        }
        $lines = [];
        foreach ($hits as $i => $hit) {
            $lines[] = '['.($i + 1).'] '.$hit->title."\n".$hit->url.($hit->snippet !== '' ? "\n".$hit->snippet : '');
        }

        return implode("\n\n", $lines);
    }
}
