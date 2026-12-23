<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Support\Net\ResolvingUrlValidator;

/**
 * SECURITY: every download URL a source returns passes through here first. A URL that is not
 * public http(s) (SSRF: private, loopback, metadata ranges, bad ports) is never returned as installable.
 * Wings fetches the URL itself later, so this is a pre-check, not a replacement for Wings' own rules.
 */
final class DownloadUrlGuard
{
    /** @var array<string, bool> verdict per URL, valid for this request only */
    private array $verdicts = [];

    public function __construct(private readonly ResolvingUrlValidator $validator)
    {
    }

    public function isSafe(string $url): bool
    {
        return $this->verdicts[$url] ??= $this->check($url);
    }

    /** The URL when it is safe, otherwise an empty string (which callers treat as "manual download"). */
    public function vet(?string $url): string
    {
        return $url !== null && $url !== '' && $this->isSafe($url) ? $url : '';
    }

    private function check(string $url): bool
    {
        try {
            // Rule 10: download URLs follow the web port rule (80/443), not the Ollama port list.
            $this->validator->vet($url, array_map('intval', (array) config('minepilot.web_allowed_ports')));

            return true;
        } catch (UnsafeUrl) {
            return false;
        }
    }
}
