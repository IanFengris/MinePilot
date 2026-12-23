<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\MessageRole;

/**
 * Decides whether the AI may request a URL it names. A URL can carry data out (injected text makes the
 * model put file content into a path or query), so it must come verbatim from a trusted origin: a USER
 * message of the main conversation, or a hit of our own web_search. Text the model wrote (answers,
 * subagent briefs, tool arguments, provider citations, other activity events) never counts.
 * Whole URLs are compared, never prefixes. Redirects are vetted by SafeHttp.
 */
final class TrustedUrls
{
    /** Id prefix of the activity events whose citations are web_search hits (set by WebActivityRecorder). */
    public const SEARCH_EVENT_PREFIX = 'websearch-';

    private const DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    /** "host.tld", optionally with port, path, query or fragment, written without a scheme. */
    private const BARE_HOST = '~^(?:[a-z0-9-]+\.)+[a-z]{2,}(?::\d+)?(?:[/?#]|$)~i';

    private const BRACKETS = [')' => '(', ']' => '[', '}' => '{'];

    private function __construct()
    {
    }

    public static function allows(ConversationState $state, string $url): bool
    {
        $wanted = self::normalize($url);
        if ($wanted === null) {
            return false;
        }
        foreach ($state->messages as $message) {
            if ($message->role === MessageRole::User && in_array($wanted, self::inText($message->text), true)) {
                return true;
            }
        }
        foreach ($state->activity as $event) {
            if (! str_starts_with($event->id, self::SEARCH_EVENT_PREFIX) || $event->status !== ActivityStatus::Completed) {
                continue;
            }
            foreach ($event->citations as $citation) {
                if (self::normalize($citation->url) === $wanted) {
                    return true;
                }
            }
        }

        return false;
    }

    /** A host written without a scheme means https. */
    public static function withScheme(string $url): string
    {
        $url = trim($url);

        return $url === '' || preg_match('~^[a-z][a-z0-9+.-]*://~i', $url) === 1 ? $url : 'https://'.$url;
    }

    /** True when a search hit only repeats an address that stands in the (AI written) query. */
    public static function isEcho(string $query, string $url): bool
    {
        $normalized = self::normalize($url);
        if ($normalized === null) {
            return false;
        }
        $tail = rtrim((string) preg_replace('~^https?://~', '', $normalized), '/');

        return in_array($normalized, self::inText($query), true)
            || (strpbrk($tail, '/?') !== false && stripos(rawurldecode($query), rawurldecode($tail)) !== false);
    }

    /** Lower-case scheme and host, no default port, no fragment, "/" for an empty path; the rest is kept. */
    private static function normalize(string $url): ?string
    {
        $url = trim($url);
        $parts = preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1 ? false : parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        if (! isset(self::DEFAULT_PORTS[$scheme]) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $port = isset($parts['port']) && $parts['port'] !== self::DEFAULT_PORTS[$scheme] ? ':'.$parts['port'] : '';
        $path = (string) ($parts['path'] ?? '');

        return $scheme.'://'.$host.$port.($path === '' ? '/' : $path).(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /** @return list<string> every complete URL written in the text, normalised */
    private static function inText(string $text): array
    {
        // "](" is split so that both halves of a markdown link are read on their own.
        $tokens = preg_split('/[\s<>"`]+/u', str_replace('](', '] (', $text)) ?: [];
        $urls = [];
        foreach ($tokens as $token) {
            $token = self::unwrap($token);
            if (preg_match('~https?://~i', $token, $match, PREG_OFFSET_CAPTURE) === 1) {
                $token = substr($token, $match[0][1]);
            } elseif (preg_match(self::BARE_HOST, $token) === 1) {
                $token = 'https://'.$token;
            } else {
                continue;
            }
            $url = self::normalize($token);
            if ($url !== null) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    /** Strips quotes, sentence punctuation and unbalanced brackets around a word. */
    private static function unwrap(string $token): string
    {
        $token = (string) preg_replace('/^[\p{Pi}\p{Pf}„\'(\[{*~_]+/u', '', $token);
        while ($token !== '') {
            $trimmed = (string) preg_replace('/[\p{Pi}\p{Pf}„\'.,;:!?*~…]+$/u', '', $token);
            $last = substr($trimmed, -1);
            if (isset(self::BRACKETS[$last]) && substr_count($trimmed, $last) > substr_count($trimmed, self::BRACKETS[$last])) {
                $trimmed = substr($trimmed, 0, -1);
            }
            if ($trimmed === $token) {
                break;
            }
            $token = $trimmed;
        }

        return $token;
    }
}
