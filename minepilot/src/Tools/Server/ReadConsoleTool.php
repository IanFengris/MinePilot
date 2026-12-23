<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Enums\AiPermission;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\FileEntry;
use MinePilot\Tools\InvalidToolArguments;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;

/**
 * read_console: returns the tail of the server log. Logs are private files, so this needs the console_read
 * permission AND a read grant for the log file or the logs folder. Never writes and never sends commands.
 */
final class ReadConsoleTool extends ReadOnlyTool
{
    public const NAME = 'read_console';

    private const LOG_DIR = 'logs';

    private const LATEST_LOG = 'logs/latest.log';

    public function __construct(
        ToolSupport $support,
        private readonly ServerGateway $gateway,
        private readonly ReadAuthorizer $reads,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.read_console.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'lines' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => (int) config('minepilot.tool_console_max_lines'),
                    'description' => __('minepilot::tools.read_console.lines', [
                        'default' => (int) config('minepilot.tool_console_default_lines'),
                        'max' => (int) config('minepilot.tool_console_max_lines'),
                    ]),
                ],
            ],
        ];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $count = $this->optionalInt($arguments, 'lines') ?? (int) config('minepilot.tool_console_default_lines');
        if ($count < 1) {
            throw InvalidToolArguments::invalid('lines');
        }
        $count = min($count, (int) config('minepilot.tool_console_max_lines'));

        $path = $this->logPath($context);
        if ($path === null) {
            return $this->support->error(__('minepilot::tools.errors.no_log'));
        }

        $lines = preg_split('/\r\n|\n|\r/', rtrim(mb_scrub($this->gateway->readFile($context->server, $path, (int) config('minepilot.console_log_max_bytes')), 'UTF-8'))) ?: [];
        $tail = array_slice($lines, -$count);

        // Redacted before it is cut. The end is kept, because a crash is at the bottom of the log.
        $body = $this->support->redactor->redactText(implode("\n", $tail));
        $room = (int) config('minepilot.tool_output_max_chars') - mb_strlen($this->header($path, $body));
        if (mb_strlen($body) > $room) {
            $body = mb_substr($body, -max(1, $room));
            $body = ltrim(strstr($body, "\n") ?: $body, "\n"); // no half line at the start
        }

        return $this->support->result($this->header($path, $body).$body);
    }

    private function header(string $path, string $body): string
    {
        return __('minepilot::tools.read_console.header', ['path' => $path, 'count' => substr_count($body, "\n") + 1])."\n";
    }

    /**
     * logs/latest.log when it exists, otherwise the newest file in logs/ (Bedrock and others).
     * The grant is checked before anything is listed or read.
     *
     * @throws ReadGrantMissing
     */
    private function logPath(ToolContext $context): ?string
    {
        $latest = $this->reads->authorize($context, self::LATEST_LOG, AiPermission::ConsoleRead);
        if ($this->gateway->fileExists($context->server, $latest)) {
            return $latest;
        }

        $folder = $this->reads->authorize($context, self::LOG_DIR, AiPermission::ConsoleRead);
        $files = array_filter(
            $this->gateway->listDirectory($context->server, $folder),
            fn (FileEntry $entry): bool => ! $entry->isDir && $this->reads->isVisible($context, $entry->path),
        );
        usort($files, static fn (FileEntry $a, FileEntry $b): int => ($b->modifiedAt?->getTimestamp() ?? 0) <=> ($a->modifiedAt?->getTimestamp() ?? 0));

        return $files === [] ? null : $files[array_key_first($files)]->path;
    }
}
