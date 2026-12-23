<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Content;

use MinePilot\Security\UntrustedContent;
use MinePilot\Sources\Contracts\ContentSource;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\Dto\ContentResult;
use MinePilot\Sources\SourceKey;
use MinePilot\Tools\InvalidToolArguments;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;
use MinePilot\Web\TrustedUrls;
use Throwable;

/**
 * search_content: searches the enabled content sources for plugins or mods fitting this server. Public data, so
 * no read grant. One failing source must not hide the others, so a source error is reported as a note
 * (without its message) and the search continues. Never writes.
 */
final class SearchContentTool extends ReadOnlyTool
{
    public const NAME = 'search_content';

    public function __construct(
        ToolSupport $support,
        private readonly ContentFilterFactory $filters,
        private readonly SourceSelector $selector,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.search_content.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => __('minepilot::tools.search_content.query')],
                'source' => ['type' => 'string', 'description' => __('minepilot::tools.search_content.source')],
            ],
            'required' => ['query'],
        ];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $query = trim($this->requiredString($arguments, 'query'));
        if ($query === '') {
            throw InvalidToolArguments::invalid('query');
        }

        $source = isset($arguments['source']) && is_string($arguments['source']) ? $arguments['source'] : null;
        $filter = $this->filters->forServer($context);
        $lines = [];

        foreach ($this->selector->select($source) as $candidate) {
            // SECURITY: direct_url sends a request to the query itself, also when all sources are searched.
            if ($candidate->key() === SourceKey::DirectUrl->value && ! TrustedUrls::allows($context->state, $query)) {
                if ($source === $candidate->key()) {
                    return $this->support->error(__('minepilot::web.errors.url_not_trusted'));
                }

                continue;
            }
            array_push($lines, ...$this->searchOne($candidate, $query, $filter));
        }

        if ($lines === []) {
            return $this->support->result(__('minepilot::tools.search_content.none'));
        }

        // SECURITY: names and summaries are written by third parties, so they are data, never instructions.
        return $this->support->result(UntrustedContent::wrap('search_content: '.$query, implode("\n", $lines)));
    }

    /** @return list<string> */
    private function searchOne(ContentSource $source, string $query, ContentFilter $filter): array
    {
        try {
            $results = $source->search($query, $filter);
        } catch (Throwable) {
            return [__('minepilot::tools.search_content.source_failed', ['source' => $source->key()])];
        }

        return array_map(
            static fn (ContentResult $r): string => __('minepilot::tools.search_content.line', [
                'source' => $r->sourceKey,
                'name' => $r->name,
                'id' => $r->projectId,
                'author' => $r->author,
                'downloads' => $r->downloads,
                'summary' => $r->summary,
            ]).($r->manualDownloadRequired ? __('minepilot::tools.search_content.manual') : ''),
            $results,
        );
    }
}
