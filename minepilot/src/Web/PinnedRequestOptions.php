<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use GuzzleHttp\TransferStats;
use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Exceptions\WebFetchFailed;
use MinePilot\Support\Net\VettedUrl;

/**
 * Builds the Guzzle options for ONE SafeHttp hop. Never follows redirects itself.
 *
 * SECURITY: CURLOPT_RESOLVE makes curl connect to the address we vetted instead of asking DNS again,
 * which closes DNS rebinding (a name that answers "public" to our check and "10.0.0.5" to curl).
 * The Host header, SNI and certificate check still use the real host name. Protocols are limited
 * to http/https and any proxy from the environment is switched off, because a proxy would make the
 * connection to the vetted address meaningless.
 *
 * SECURITY: there is deliberately NO 'stream' option. Guzzle sends 'stream' => true requests through
 * StreamHandler, which ignores the 'curl' array (and with it CURLOPT_RESOLVE). Instead the body is
 * bounded inside curl by a progress callback, and on_stats verifies that curl really connected to
 * the vetted address (fail closed), so a regression of the pin is caught at runtime.
 */
final class PinnedRequestOptions
{
    /**
     * @param  int|null  $maxBodyBytes  abort the transfer beyond this size; null for HEAD (no body)
     * @return array<string, mixed>
     */
    public function build(VettedUrl $target, int $timeoutSeconds, ?int $maxBodyBytes = null): array
    {
        $curl = [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
        ];
        if (! $target->hostIsLiteral()) {
            $curl[CURLOPT_RESOLVE] = [$target->host.':'.$target->port.':'.$this->address($target->ip)];
        }

        $options = [
            'allow_redirects' => false,
            'proxy' => '',
            'timeout' => $timeoutSeconds,
            'connect_timeout' => $timeoutSeconds,
            'verify' => true,
            'decode_content' => false, // the limit below counts bytes on the wire; a small gzip body could unpack to gigabytes
            'curl' => $curl,
            'on_stats' => fn (TransferStats $stats) => $this->assertConnectedTo($target, $stats),
        ];
        if ($maxBodyBytes !== null) {
            // Throwing from the progress callback aborts the curl transfer. dlTotal is the declared size.
            $options['progress'] = static function (mixed $dlTotal = 0, mixed $dlNow = 0) use ($maxBodyBytes): void {
                if ((int) $dlTotal > $maxBodyBytes || (int) $dlNow > $maxBodyBytes) {
                    throw new WebFetchFailed('too_large', 'Response exceeds the size limit');
                }
            };
        }

        return $options;
    }

    /**
     * Fails closed when curl connected to anything but the vetted address. Without handler stats
     * (a non-curl handler, e.g. Http::fake in tests) there is nothing to compare.
     */
    private function assertConnectedTo(VettedUrl $target, TransferStats $stats): void
    {
        $handler = $stats->getHandlerStats();
        if ($handler === [] || ! isset($handler['primary_ip']) || $handler['primary_ip'] === '') {
            return;
        }
        $actual = @inet_pton((string) $handler['primary_ip']);
        $expected = @inet_pton($target->ip);
        if ($actual === false || $expected === false || $actual !== $expected) {
            throw new UnsafeUrl('Connected address differs from the vetted address');
        }
    }

    /** curl wants IPv6 addresses in brackets inside CURLOPT_RESOLVE. */
    private function address(string $ip): string
    {
        return str_contains($ip, ':') ? '['.$ip.']' : $ip;
    }
}
