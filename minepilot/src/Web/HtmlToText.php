<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Turns HTML into readable plain text for the AI: scripts, styles, navigation and other page chrome
 * are dropped, headings become "# Title" lines, links become "text (url)". Never executes or
 * fetches anything. Output is capped at config('minepilot.web_text_max_chars').
 */
final class HtmlToText
{
    /** Elements removed together with their content. */
    private const REMOVED = ['script', 'style', 'noscript', 'template', 'svg', 'iframe', 'canvas', 'object', 'embed',
        'nav', 'footer', 'aside', 'form', 'head', 'button', 'select', 'textarea'];

    private const HEADINGS = ['h1' => '#', 'h2' => '##', 'h3' => '###', 'h4' => '####', 'h5' => '#####', 'h6' => '######'];

    private const BLOCKS = ['p', 'div', 'section', 'article', 'main', 'header', 'ul', 'ol', 'li', 'table', 'tr',
        'blockquote', 'dl', 'dt', 'dd', 'figure', 'figcaption', 'br', 'hr'];

    public function __construct(private readonly RedirectLocation $locations)
    {
    }

    public function convert(string $html, string $baseUrl): PageContent
    {
        $document = $this->load($html);
        $title = $this->title($document);
        $this->removeChrome($document);
        $root = $document->getElementsByTagName('body')->item(0) ?? $document->documentElement;
        $text = $root === null ? '' : $this->tidy($this->render($root, $baseUrl));

        $max = (int) config('minepilot.web_text_max_chars');
        $truncated = mb_strlen($text) > $max;

        return new PageContent($baseUrl, $title, $truncated ? mb_substr($text, 0, $max) : $text, $truncated);
    }

    private function load(string $html): DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // The prefix makes libxml read the input as UTF-8 (PageFetcher converts the charset first).
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    private function title(DOMDocument $document): string
    {
        $node = $document->getElementsByTagName('title')->item(0);

        return $node === null ? '' : trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
    }

    private function removeChrome(DOMDocument $document): void
    {
        foreach (self::REMOVED as $tag) {
            $nodes = [];
            foreach ($document->getElementsByTagName($tag) as $node) {
                $nodes[] = $node; // the list is live, so collect first
            }
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
    }

    private function render(DOMNode $node, string $baseUrl): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= match (true) {
                $child instanceof DOMText => (string) preg_replace('/\s+/u', ' ', $child->data),
                $child instanceof DOMElement => $this->element($child, $baseUrl),
                default => '',
            };
        }

        return $out;
    }

    private function element(DOMElement $element, string $baseUrl): string
    {
        $tag = strtolower($element->tagName);
        if (isset(self::HEADINGS[$tag])) {
            return "\n\n".self::HEADINGS[$tag].' '.trim($this->render($element, $baseUrl))."\n\n";
        }
        if ($tag === 'a') {
            return $this->link($element, $baseUrl);
        }
        if ($tag === 'pre') {
            return "\n\n".trim($element->textContent, "\n")."\n\n";
        }
        $inner = $this->render($element, $baseUrl);

        return match (true) {
            $tag === 'li' => "\n- ".trim($inner),
            $tag === 'br' => "\n",
            in_array($tag, self::BLOCKS, true) => "\n".$inner."\n",
            default => $inner,
        };
    }

    private function link(DOMElement $element, string $baseUrl): string
    {
        $label = trim($this->render($element, $baseUrl));
        $href = $this->locations->resolve($baseUrl, $element->getAttribute('href'));
        // Only web links are shown; javascript:, data: and mailto: stay out of the text.
        $isWeb = $href !== null && preg_match('#^https?://#i', $href) === 1;

        return ($label !== '' && $isWeb) ? $label.' ('.$href.')' : $label;
    }

    private function tidy(string $text): string
    {
        $text = (string) preg_replace('/[ \t]*\n[ \t]*/u', "\n", $text);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }
}
