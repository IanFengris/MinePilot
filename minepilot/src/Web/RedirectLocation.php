<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

/** Resolves a Location header or a page link against the URL it was found on (RFC 3986, simplified). */
final class RedirectLocation
{
    /** Returns the absolute URL, or null when the reference is empty or not resolvable. */
    public function resolve(string $base, string $reference): ?string
    {
        $reference = trim($reference);
        $parts = parse_url($base);
        if ($reference === '' || ! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $reference) === 1) {
            return $reference; // absolute; the caller vets the scheme
        }

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = (string) ($parts['path'] ?? '/');

        return match (true) {
            str_starts_with($reference, '//') => $parts['scheme'].':'.$reference,
            str_starts_with($reference, '/') => $origin.$reference,
            str_starts_with($reference, '?') => $origin.$path.$reference,
            str_starts_with($reference, '#') => $origin.$path.(isset($parts['query']) ? '?'.$parts['query'] : '').$reference,
            default => $origin.substr($path, 0, (int) strrpos($path, '/') + 1).$reference,
        };
    }
}
