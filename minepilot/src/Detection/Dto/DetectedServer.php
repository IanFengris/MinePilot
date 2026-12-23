<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection\Dto;

use MinePilot\Enums\Edition;
use MinePilot\Enums\ServerSoftware;

/**
 * Result of Minecraft detection for one server.
 *
 * SECURITY: $versionFromFiles and $properties come from private server files. Callers without
 * file access must only ever receive the result of withoutPrivateData().
 */
final readonly class DetectedServer
{
    /** @param array<string, string> $properties allow-listed server.properties values (never secrets) */
    public function __construct(
        public ServerSoftware $software,
        public Edition $edition,
        public ?string $mcVersion = null,
        public bool $versionFromFiles = false,
        public array $properties = [],
        public ?string $publicVersion = null,
    ) {
    }

    public function isMinecraft(): bool
    {
        return $this->software->isSupported();
    }

    /** Copy without anything that was read from private files. */
    public function withoutPrivateData(): self
    {
        return new self($this->software, $this->edition, $this->versionFromFiles ? $this->publicVersion : $this->mcVersion);
    }

    /** Copy that follows an admin's EggMapping instead of the automatic result. */
    public function withSoftware(ServerSoftware $software, Edition $edition): self
    {
        return new self($software, $edition, $this->mcVersion, $this->versionFromFiles, $this->properties, $this->publicVersion);
    }

    /** @return array{software: string, edition: string, mc_version: ?string, version_from_files: bool, properties: array<string, string>, public_version: ?string} */
    public function toArray(): array
    {
        return [
            'software' => $this->software->value,
            'edition' => $this->edition->value,
            'mc_version' => $this->mcVersion,
            'version_from_files' => $this->versionFromFiles,
            'properties' => $this->properties,
            'public_version' => $this->publicVersion,
        ];
    }

    /** @param array{software: string, edition: string, mc_version: ?string, version_from_files: bool, properties: array<string, string>, public_version?: ?string} $data */
    public static function fromArray(array $data): self
    {
        return new self(
            ServerSoftware::from($data['software']),
            Edition::from($data['edition']),
            $data['mc_version'],
            $data['version_from_files'],
            $data['properties'],
            $data['public_version'] ?? null, // missing in results cached before this field existed
        );
    }
}
