<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

/** Which file names and sniffed MIME types are allowed for each attachment kind (requirement R17). */
final class AttachmentTypes
{
    /** Text-like extensions. */
    private const TEXT_EXTENSIONS = ['txt', 'log', 'yml', 'yaml', 'json', 'toml', 'properties', 'conf', 'cfg', 'md'];

    /** Image extension => the one MIME type finfo must report for it. */
    private const IMAGE_MIMES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
    ];

    private const ZIP_EXTENSION = 'zip';

    /** @var list<string> */
    private const ZIP_MIMES = ['application/zip', 'application/x-zip-compressed'];

    /** Sniffed types accepted for text besides everything starting with "text/". */
    private const TEXT_MIMES = [
        'application/json', 'application/x-empty', 'inode/x-empty',
        'application/yaml', 'application/x-yaml', 'application/toml',
    ];

    private const TEXT_PREFIX = 'text/';

    public function extension(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    public function kindFor(string $name): ?AttachmentKind
    {
        $extension = $this->extension($name);

        return match (true) {
            in_array($extension, self::TEXT_EXTENSIONS, true) => AttachmentKind::Text,
            isset(self::IMAGE_MIMES[$extension]) => AttachmentKind::Image,
            $extension === self::ZIP_EXTENSION => AttachmentKind::Zip,
            default => null,
        };
    }

    /** True when the content sniffed by finfo is what the file name promises. */
    public function mimeMatches(AttachmentKind $kind, string $name, string $sniffed): bool
    {
        return match ($kind) {
            AttachmentKind::Text => str_starts_with($sniffed, self::TEXT_PREFIX) || in_array($sniffed, self::TEXT_MIMES, true),
            AttachmentKind::Image => (self::IMAGE_MIMES[$this->extension($name)] ?? null) === $sniffed,
            AttachmentKind::Zip => in_array($sniffed, self::ZIP_MIMES, true),
        };
    }
}
