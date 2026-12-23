<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Content;

use MinePilot\Exceptions\MinePilotException;
use MinePilot\Security\UntrustedContent;
use MinePilot\Sources\Dto\ContentVersion;
use MinePilot\Sources\SourceKey;
use MinePilot\Tools\InvalidToolArguments;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;
use MinePilot\Web\TrustedUrls;
use Throwable;

/**
 * get_content_versions: lists downloadable versions of one project, filtered for this server. Public data, so
 * no read grant. Never downloads or installs anything (installing is a plan step).
 */
final class GetContentVersionsTool extends ReadOnlyTool
{
    public const NAME = 'get_content_versions';

    public function __construct(
        ToolSupport $support,
        private readonly SourceSelector $selector,
        private readonly ContentFilterFactory $filters,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.get_content_versions.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'source' => ['type' => 'string', 'description' => __('minepilot::tools.get_content_versions.source')],
                'project_id' => ['type' => 'string', 'description' => __('minepilot::tools.get_content_versions.project_id')],
            ],
            'required' => ['source', 'project_id'],
        ];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $key = $this->requiredString($arguments, 'source');
        if ($key === '') {
            throw InvalidToolArguments::missing('source');
        }
        $source = $this->selector->select($key)[0];
        // SECURITY: for direct_url the project id is a URL that gets a request.
        if ($source->key() === SourceKey::DirectUrl->value
            && ! TrustedUrls::allows($context->state, $this->requiredString($arguments, 'project_id'))) {
            return $this->support->error(__('minepilot::web.errors.url_not_trusted'));
        }

        try {
            $versions = $source->versions(
                $this->requiredString($arguments, 'project_id'),
                $this->filters->forServer($context),
            );
        } catch (MinePilotException $error) {
            throw $error;
        } catch (Throwable) {
            // A failing third-party API must not crash the agent step; its message could carry request details.
            return $this->support->error(__('minepilot::tools.get_content_versions.failed', ['source' => $key]));
        }

        if ($versions === []) {
            return $this->support->result(__('minepilot::tools.get_content_versions.none'));
        }

        // SECURITY: version and file names come from third parties; wrap them as untrusted data.
        return $this->support->result(UntrustedContent::wrap(
            'get_content_versions: '.$key.'/'.$this->requiredString($arguments, 'project_id'),
            implode("\n", array_map($this->line(...), $versions)),
        ));
    }

    private function line(ContentVersion $version): string
    {
        $any = __('minepilot::tools.get_content_versions.any');

        return __('minepilot::tools.get_content_versions.line', [
            'id' => $version->id,
            'name' => $version->name,
            'file' => $version->fileName,
            'games' => $version->gameVersions === [] ? $any : implode(', ', $version->gameVersions),
            'loaders' => $version->loaders === [] ? $any : implode(', ', $version->loaders),
            'trust' => __('minepilot::tools.get_content_versions.'.($version->trusted ? 'trusted' : 'untrusted')),
        ]);
    }
}
