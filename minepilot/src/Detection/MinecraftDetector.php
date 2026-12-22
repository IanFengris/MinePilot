<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Detection\Dto\DetectedServer;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Support\CacheKeys;
use Throwable;

/**
 * Recognises which Minecraft software a server runs. Reads files through the ServerGateway as the
 * system, caches the full result, and hides everything from private files unless the caller may read them.
 * Never mutates the server (it only creates EggMapping rows).
 */
final class MinecraftDetector
{
    /** Used when config('minepilot.detection_cache_minutes') is missing (plan MC-10: 10 minutes). */
    private const DEFAULT_CACHE_MINUTES = 10;

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly DetectionRules $rules,
        private readonly ServerMetadataReader $metadata,
        private readonly ServerPropertiesReader $properties,
        private readonly VersionDetector $versions,
        private readonly EggMappingStore $mappings,
    ) {
    }

    /**
     * @param bool $callerMayReadFiles true only when the acting user may read private server files.
     *        When false, file contents (server.properties values, file-derived version) are left out;
     *        software and edition (egg metadata and file names) are always returned.
     */
    public function detect(Server $server, bool $callerMayReadFiles): DetectedServer
    {
        $minutes = (int) config('minepilot.detection_cache_minutes', self::DEFAULT_CACHE_MINUTES);
        $data = Cache::remember(
            CacheKeys::detection((int) $server->id),
            now()->addMinutes($minutes),
            fn (): array => $this->build($server)->toArray(),
        );

        // Applied after the cache so an admin's edit takes effect at once.
        $result = $this->applyAdminMapping($server, DetectedServer::fromArray($data));

        return $callerMayReadFiles ? $result : $result->withoutPrivateData();
    }

    /** Drops the cached result, e.g. after the server software was changed. */
    public function forget(Server $server): void
    {
        Cache::forget(CacheKeys::detection((int) $server->id));
    }

    private function build(Server $server): DetectedServer
    {
        $facts = $this->metadata->facts($server);
        $software = $this->rules->match($facts, $this->fileProbe($server));

        if ($facts->eggId !== null) {
            $this->mappings->createIfMissing($facts->eggId, $software);
        }

        $values = $this->properties->read($server);
        $fileVersion = $this->versions->fromVersionHistory($server) ?? $this->properties->version($values);
        $publicVersion = $this->metadata->versionFromVariables($server);

        return new DetectedServer(
            $software,
            $software->edition(),
            $publicVersion ?? $fileVersion,
            $publicVersion === null && $fileVersion !== null,
            $this->properties->allowList($values),
        );
    }

    private function applyAdminMapping(Server $server, DetectedServer $detected): DetectedServer
    {
        $mapping = $server->egg_id === null ? null : $this->mappings->find((int) $server->egg_id);

        // An admin's choice (detected_automatically = false) wins over the automatic result.
        return $mapping !== null && ! $mapping->detected_automatically
            ? $detected->withSoftware($mapping->software, $mapping->edition)
            : $detected;
    }

    /** @return Closure(string): bool */
    private function fileProbe(Server $server): Closure
    {
        $known = [];

        return function (string $path) use ($server, &$known): bool {
            return $known[$path] ??= $this->exists($server, $path);
        };
    }

    private function exists(Server $server, string $path): bool
    {
        try {
            return $this->gateway->fileExists($server, '/'.$path);
        } catch (Throwable $e) {
            // Detection must keep working without file access; log ids only (plan 2.5).
            Log::channel(config('minepilot.log_channel'))->info('minepilot detection could not probe a file', ['server_id' => $server->id, 'error' => $e::class]);

            return false;
        }
    }
}
