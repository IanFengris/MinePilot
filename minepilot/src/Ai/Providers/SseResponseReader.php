<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use MinePilot\Exceptions\ProviderError;

/**
 * Reads a Responses API server-sent-event body and returns the final response object.
 * Only "response.completed" (or "response.incomplete") counts as success; a stream that ends
 * without it is an interrupted stream and fails (OpenAI models-and-inference guide).
 */
final class SseResponseReader
{
    private const DATA_PREFIX = 'data:';

    public function __construct(private readonly ProviderErrorMapper $errors)
    {
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ProviderError
     */
    public function completedResponse(string $body): array
    {
        $items = [];
        foreach (preg_split('/\r\n|\n|\r/', $body) ?: [] as $line) {
            $event = $this->decode($line);
            if ($event === null) {
                continue;
            }

            switch ($event['type'] ?? '') {
                case 'response.output_item.done':
                    $items[] = (array) ($event['item'] ?? []);
                    break;
                case 'response.completed':
                case 'response.incomplete':
                    return $this->withOutput((array) ($event['response'] ?? []), $items);
                case 'response.failed':
                    throw $this->errors->fromPayload(['error' => ((array) ($event['response'] ?? []))['error'] ?? []]);
                case 'error':
                    throw $this->errors->fromPayload($event);
            }
        }

        throw $this->errors->unavailable('stream_incomplete');
    }

    /** @return array<string, mixed>|null */
    private function decode(string $line): ?array
    {
        if (! str_starts_with($line, self::DATA_PREFIX)) {
            return null;
        }
        $event = json_decode(trim(substr($line, strlen(self::DATA_PREFIX))), true);

        return is_array($event) ? $event : null;
    }

    /**
     * Some streams end with an empty "output"; the finished items were then only sent as events.
     *
     * @param  array<string, mixed>  $response
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function withOutput(array $response, array $items): array
    {
        if (empty($response['output'])) {
            $response['output'] = $items;
        }

        return $response;
    }
}
