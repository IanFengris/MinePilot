<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources\Dto;

/**
 * A downloadable version of a project. trusted=false for direct URLs.
 * manualDownloadRequired (downloadUrl is then empty): the author or site does not allow automatic download.
 */
final readonly class ContentVersion
{
    /**
     * @param  list<string>  $gameVersions
     * @param  list<string>  $loaders
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $fileName,
        public string $downloadUrl,
        public ?string $sha1,
        public ?string $sha512,
        public array $gameVersions,
        public array $loaders,
        public string $author,
        public string $sourceKey,
        public bool $trusted,
        public ?string $sha256 = null,
        public bool $manualDownloadRequired = false,
    ) {
    }
}
