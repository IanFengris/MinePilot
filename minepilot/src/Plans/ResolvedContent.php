<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Sources\Dto\ContentVersion;

/** A content version together with its destination folder and the compatibility result. Data only. */
final readonly class ResolvedContent
{
    /** @param list<string> $warnings */
    public function __construct(
        public ContentVersion $version,
        public string $directory,
        public bool $compatible,
        public array $warnings,
    ) {
    }

    public function path(): string
    {
        return $this->directory.'/'.$this->version->fileName;
    }

    /** Pins what is downloaded: the plan hash covers it, so the download cannot change after approval. */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->version->downloadUrl,
            $this->version->fileName,
            $this->directory,
            $this->version->sha1,
            $this->version->sha512,
            $this->version->sha256,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function hasHash(): bool
    {
        return ($this->version->sha512 ?? $this->version->sha256 ?? $this->version->sha1) !== null;
    }
}
