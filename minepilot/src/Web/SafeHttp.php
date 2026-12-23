<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Exceptions\WebFetchFailed;
use MinePilot\Support\Net\ResolvingUrlValidator;

/**
 * The ONLY way MinePilot fetches an arbitrary URL from the internet (plan 9.10). Never talks to
 * private networks and never trusts what it downloads.
 *
 * Per hop: only http/https, ports from config('minepilot.web_allowed_ports'), no credentials in the URL,
 * the host is resolved HERE and every address must be public (IPv4 and IPv6, see IpRanges), then the
 * request is pinned to the vetted address with CURLOPT_RESOLVE (PinnedRequestOptions) so curl cannot
 * resolve again, and the connected address is verified through on_stats. Redirects are followed manually, at most config('minepilot.web_max_redirects'),
 * and every Location is vetted like the first URL. The body size is capped inside curl (progress callback) and again by BoundedBodyReader.
 *
 * HTTP client: Laravel Http with withOptions(['curl' => ...]) because Laravel's Http facade is built on
 * Guzzle's curl handler (NO 'stream' option, which would select StreamHandler), which passes the
 * 'curl' option array straight to curl_setopt_array.
 */
final class SafeHttp
{
    private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    public function __construct(
        private readonly ResolvingUrlValidator $validator,
        private readonly PinnedRequestOptions $options,
        private readonly RedirectLocation $locations,
        private readonly BoundedBodyReader $reader,
    ) {
    }

    /**
     * @throws UnsafeUrl when the URL or a redirect target is not allowed
     * @throws WebFetchFailed when the answer is too large or the request fails
     */
    public function get(string $url, int $maxBytes, int $timeout): SafeResponse
    {
        return $this->follow('GET', $url, $maxBytes, $timeout);
    }

    /**
     * Same rules as get(); only status and headers (lower-case names, first value) are returned.
     *
     * @return array{status: int, headers: array<string, string>}
     */
    public function head(string $url): array
    {
        $response = $this->follow('HEAD', $url, 0, (int) config('minepilot.web_head_timeout_seconds'));

        return ['status' => $response->status, 'headers' => $response->headers];
    }

    private function follow(string $method, string $url, int $maxBytes, int $timeout): SafeResponse
    {
        $maxRedirects = (int) config('minepilot.web_max_redirects');
        $ports = array_map('intval', (array) config('minepilot.web_allowed_ports'));
        $current = $url;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            // SECURITY: vet before every request, including each redirect target.
            $target = $this->validator->vet($current, $ports);
            $response = $this->send($method, $current, $this->options->build($target, $timeout, $method === 'HEAD' ? null : $maxBytes));

            if (! in_array($response->status(), self::REDIRECT_STATUSES, true)) {
                return $this->toSafeResponse($method, $response, $current, $maxBytes);
            }
            $next = $this->locations->resolve($current, (string) $response->header('Location'));
            if ($next === null) {
                throw new WebFetchFailed('bad_redirect', 'Redirect without a usable Location');
            }
            $current = $next;
        }

        throw new UnsafeUrl('Too many redirects');
    }

    /** @param array<string, mixed> $options */
    private function send(string $method, string $url, array $options): Response
    {
        try {
            return Http::withOptions($options)
                ->withoutRedirecting()
                ->withUserAgent((string) config('minepilot.web_user_agent'))
                ->send($method, $url);
        } catch (\Throwable $error) {
            // A callback abort (too large, wrong connected address) may arrive wrapped by Guzzle/Laravel.
            for ($e = $error; $e !== null; $e = $e->getPrevious()) {
                if ($e instanceof MinePilotException) {
                    throw $e;
                }
            }

            throw new WebFetchFailed('network', 'Connection failed');
        }
    }

    private function toSafeResponse(string $method, Response $response, string $finalUrl, int $maxBytes): SafeResponse
    {
        $headers = [];
        foreach ($response->headers() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }
        $declared = (int) ($headers['content-length'] ?? 0);
        if ($method !== 'HEAD' && $declared > $maxBytes) {
            throw new WebFetchFailed('too_large', 'Declared size exceeds the limit');
        }
        $body = $method === 'HEAD' ? '' : $this->reader->read($response->toPsrResponse()->getBody(), $maxBytes);

        return new SafeResponse($response->status(), $headers, $body, $finalUrl);
    }
}
