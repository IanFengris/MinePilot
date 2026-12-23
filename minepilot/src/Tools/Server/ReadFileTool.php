<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Security\SecretRedactor;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Tools\InvalidToolArguments;
use MinePilot\Tools\ReadOnlyTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use MinePilot\Tools\ToolSupport;

/**
 * read_file: returns a text file (optionally a line range) after the read-grant check, with secrets redacted.
 * Never writes. Files over minepilot.max_file_read_bytes are refused by the gateway.
 */
final class ReadFileTool extends ReadOnlyTool
{
    public const NAME = 'read_file';

    public function __construct(
        ToolSupport $support,
        private readonly ServerGateway $gateway,
        private readonly ReadAuthorizer $reads,
        private readonly SecretRedactor $redactor,
    ) {
        parent::__construct($support);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return __('minepilot::tools.read_file.description');
    }

    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => ['type' => 'string', 'description' => __('minepilot::tools.read_file.path')],
                'start_line' => ['type' => 'integer', 'minimum' => 1, 'description' => __('minepilot::tools.read_file.start_line')],
                'end_line' => ['type' => 'integer', 'minimum' => 1, 'description' => __('minepilot::tools.read_file.end_line')],
            ],
            'required' => ['path'],
        ];
    }

    protected function execute(ToolContext $context, array $arguments): ToolResult
    {
        $path = $this->reads->authorize($context, $this->requiredString($arguments, 'path'));
        $start = $this->optionalInt($arguments, 'start_line');
        $end = $this->optionalInt($arguments, 'end_line');
        if (($start !== null && $start < 1) || ($end !== null && $end < 1) || ($start !== null && $end !== null && $start > $end)) {
            throw InvalidToolArguments::invalid('start_line');
        }

        // SECURITY: redact the whole file first, so a secret can never be split by the line range.
        $content = $this->redactor->redactFile($path, mb_scrub($this->gateway->readFile($context->server, $path), 'UTF-8'));

        return $this->support->result($this->slice($path, $content, $start, $end));
    }

    private function slice(string $path, string $content, ?int $start, ?int $end): string
    {
        if ($content === '') {
            return __('minepilot::tools.read_file.empty', ['path' => $path]);
        }

        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $total = count($lines);
        $from = min($start ?? 1, $total);
        $to = min($end ?? $total, $total);
        $header = __('minepilot::tools.read_file.header', ['path' => $path, 'start' => $from, 'end' => $to, 'total' => $total]);

        return $header."\n".implode("\n", array_slice($lines, $from - 1, $to - $from + 1));
    }
}
