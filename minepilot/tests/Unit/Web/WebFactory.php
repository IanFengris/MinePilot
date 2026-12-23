<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Web;

use MinePilot\Support\Net\ResolvingUrlValidator;
use MinePilot\Tests\Unit\Connections\ArrayHostResolver;
use MinePilot\Web\BoundedBodyReader;
use MinePilot\Web\HtmlToText;
use MinePilot\Web\PageFetcher;
use MinePilot\Web\PinnedRequestOptions;
use MinePilot\Web\RedirectLocation;
use MinePilot\Web\SafeHttp;

/** Builds the web classes for tests with a fixed DNS table, so nothing touches the network. */
final class WebFactory
{
    public const PUBLIC_IP = '93.184.216.34';

    public static function safeHttp(): SafeHttp
    {
        $resolver = new ArrayHostResolver([
            'example.com' => [self::PUBLIC_IP],
            'other.example.org' => [self::PUBLIC_IP],
            'internal.example.com' => ['10.0.0.5'],
            'metadata.example.com' => ['169.254.169.254'],
            'mixed.example.com' => [self::PUBLIC_IP, '192.168.1.5'],
            'rebind6.example.com' => ['fe80::1'],
            'mapped.example.com' => ['::ffff:7f00:1'],
            'v6.example.com' => ['2606:2800:220:1:248:1893:25c8:1946'],
        ]);

        return new SafeHttp(new ResolvingUrlValidator($resolver), new PinnedRequestOptions(), new RedirectLocation(), new BoundedBodyReader());
    }

    public static function pageFetcher(): PageFetcher
    {
        return new PageFetcher(self::safeHttp(), new HtmlToText(new RedirectLocation()));
    }
}
