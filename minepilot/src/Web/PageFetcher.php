<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use MinePilot\Exceptions\WebFetchFailed;

/**
 * Downloads one page through SafeHttp and converts it to plain text. Never fetches without SafeHttp
 * and never interprets the page: the result is untrusted data.
 */
final class PageFetcher
{
    public function __construct(
        private readonly SafeHttp $http,
        private readonly HtmlToText $converter,
    ) {
    }

    /**
     * @throws \MinePilot\Exceptions\UnsafeUrl blocked URL or redirect
     * @throws WebFetchFailed bad status, content type, size or network
     */
    public function fetch(string $url): PageContent
    {
        $response = $this->http->get(
            $url,
            (int) config('minepilot.web_fetch_max_bytes'),
            (int) config('minepilot.web_fetch_timeout_seconds'),
        );
        if (! $response->isSuccess()) {
            throw new WebFetchFailed('bad_status', 'HTTP status '.$response->status);
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if (! in_array($contentType, (array) config('minepilot.web_allowed_content_types'), true)) {
            throw new WebFetchFailed('unsupported_type', 'Content type not supported');
        }
        if (! in_array(strtolower((string) $response->header('Content-Encoding')), ['', 'identity'], true)) {
            throw new WebFetchFailed('unsupported_type', 'Compressed answer'); // never asked for and never unpacked
        }
        $body = $this->toUtf8($response->body, (string) $response->header('Content-Type'));

        if ($contentType === 'text/plain') {
            $max = (int) config('minepilot.web_text_max_chars');

            return new PageContent($response->finalUrl, '', mb_substr($body, 0, $max), mb_strlen($body) > $max);
        }

        return $this->converter->convert($body, $response->finalUrl);
    }

    private function toUtf8(string $body, string $contentTypeHeader): string
    {
        if (preg_match('/charset=["\']?([\w-]+)/i', $contentTypeHeader, $match) === 1 && strtolower($match[1]) !== 'utf-8') {
            try {
                return mb_convert_encoding($body, 'UTF-8', $match[1]);
            } catch (\ValueError) {
                // unknown charset name: fall through and treat the bytes as UTF-8
            }
        }

        return mb_convert_encoding($body, 'UTF-8', 'UTF-8'); // replaces invalid byte sequences
    }
}
