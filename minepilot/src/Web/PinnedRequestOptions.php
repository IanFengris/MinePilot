<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use MinePilot\Support\Net\VettedUrl;

/**
 * Builds the Guzzle options for ONE SafeHttp hop. Never follows redirects itself.
 *
 * SECURITY: CURLOPT_RESOLVE makes curl connect to the address we vetted instead of asking DNS again,
 * which closes DNS rebinding (a name that answers "public" to our check and "10.0.0.5" to curl).
 * The Host header, SNI and certificate check still use the real host name. Protocols are limited
 * to http/https and any proxy from the environment is switched off, because a proxy would make the
 * connection to the vetted address meaningless.
 */
final class PinnedRequestOptions
{
    /**
     * @return array<string, mixed>
     */
    public function build(VettedUrl $target, int $timeoutSeconds): array
    {
        $curl = [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
        ];
        if (! $target->hostIsLiteral()) {
            $curl[CURLOPT_RESOLVE] = [$target->host.':'.$target->port.':'.$this->address($target->ip)];
        }

        return [
            'allow_redirects' => false,
            'stream' => true,
            'proxy' => '',
            'timeout' => $timeoutSeconds,
            'connect_timeout' => $timeoutSeconds,
            'verify' => true,
            'curl' => $curl,
        ];
    }

    /** curl wants IPv6 addresses in brackets inside CURLOPT_RESOLVE. */
    private function address(string $ip): string
    {
        return str_contains($ip, ':') ? '['.$ip.']' : $ip;
    }
}
