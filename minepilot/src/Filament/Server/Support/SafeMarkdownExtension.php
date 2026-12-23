<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;

/**
 * SECURITY: AI text is steerable by web pages, files and attachments. An image would be loaded by the browser
 * without a click and could carry data in its address, so images are never rendered. Links open in a new tab
 * without opener or referrer.
 */
final class SafeMarkdownExtension implements ExtensionInterface
{
    private const IMAGE_RENDERER_PRIORITY = 10;

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addRenderer(Image::class, new ImageAsTextRenderer(), self::IMAGE_RENDERER_PRIORITY);
        $environment->addEventListener(DocumentParsedEvent::class, $this->hardenLinks(...));
    }

    public function hardenLinks(DocumentParsedEvent $event): void
    {
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Link) {
                $node->data->set('attributes/target', '_blank');
                $node->data->set('attributes/rel', 'noopener noreferrer nofollow');
            }
        }
    }
}
