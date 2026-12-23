<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Web;

use MinePilot\Tests\TestCase;
use MinePilot\Web\HtmlToText;
use MinePilot\Web\RedirectLocation;

final class HtmlToTextTest extends TestCase
{
    private function convert(string $html): \MinePilot\Web\PageContent
    {
        return (new HtmlToText(new RedirectLocation()))->convert($html, 'https://example.com/docs/page');
    }

    public function test_strips_scripts_styles_and_navigation(): void
    {
        $page = $this->convert('<html><head><title> My  Page </title><style>.x{color:red}</style></head><body>'
            .'<nav>MENU</nav><script>alert("hack")</script><p>Real text</p><footer>FOOT</footer></body></html>');

        expect($page->title)->toBe('My Page')
            ->and($page->text)->toContain('Real text')
            ->and($page->text)->not->toContain('MENU')
            ->and($page->text)->not->toContain('alert')
            ->and($page->text)->not->toContain('color:red')
            ->and($page->text)->not->toContain('FOOT');
    }

    public function test_keeps_headings_lists_and_links(): void
    {
        $page = $this->convert('<body><h1>Title</h1><p>See <a href="/guide">the guide</a> and <a href="https://other.org/x">other</a>.</p>'
            .'<h2>Sub</h2><ul><li>one</li><li>two</li></ul><a href="javascript:evil()">bad</a></body>');

        expect($page->text)->toContain('# Title')
            ->and($page->text)->toContain('## Sub')
            ->and($page->text)->toContain('the guide (https://example.com/guide)')
            ->and($page->text)->toContain('other (https://other.org/x)')
            ->and($page->text)->toContain("- one\n- two")
            ->and($page->text)->not->toContain('javascript');
    }

    public function test_caps_the_text_and_reports_truncation(): void
    {
        config()->set('minepilot.web_text_max_chars', 50);

        $page = $this->convert('<body><p>'.str_repeat('word ', 100).'</p></body>');

        expect(mb_strlen($page->text))->toBeLessThanOrEqual(50)->and($page->truncated)->toBeTrue();
    }

    public function test_short_text_is_not_truncated_and_broken_html_is_tolerated(): void
    {
        $page = $this->convert('<div><p>unclosed <b>bold');

        expect($page->truncated)->toBeFalse()->and($page->text)->toContain('unclosed bold');
    }
}
