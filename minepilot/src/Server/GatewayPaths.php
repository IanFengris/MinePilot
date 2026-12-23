<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server;

use MinePilot\Access\PathGuard;
use MinePilot\Exceptions\PathNotAllowed;

/**
 * Path convention of the ServerGateway: every public path is ROOT-RELATIVE as produced by
 * PathGuard::normalize (e.g. "plugins/a.jar", "" is the root). Only daemon() adds the leading "/"
 * that Wings expects. Shared by PelicanServerGateway and FakeServerGateway so both accept the same input.
 */
final class GatewayPaths
{
    public function __construct(private readonly PathGuard $guard)
    {
    }

    /** Normalizes and refuses denied paths. The root ("" or "/") is allowed. */
    public function allowed(string $path): string
    {
        return $this->guard->assertAllowed($path);
    }

    /**
     * Validated child of a folder. $name must be a single plain file name: a name with a slash
     * could differ between the checked and the used path.
     *
     * @throws PathNotAllowed
     */
    public function child(string $dir, string $name): string
    {
        if (in_array($name, ['', '.', '..'], true) || str_contains($name, '/') || str_contains($name, '\\')) {
            throw new PathNotAllowed($name);
        }
        $dir = $this->allowed($dir);

        return $this->allowed($dir === '' ? $name : $dir.'/'.$name);
    }

    /** Path of a directory entry returned by a listing; not checked against the deny list (listings may show it). */
    public function listed(string $dir, string $name): string
    {
        return $dir === '' ? $name : $dir.'/'.$name;
    }

    public function parent(string $relative): string
    {
        $pos = strrpos($relative, '/');

        return $pos === false ? '' : substr($relative, 0, $pos);
    }

    public function basename(string $relative): string
    {
        $pos = strrpos($relative, '/');

        return $pos === false ? $relative : substr($relative, $pos + 1);
    }

    /** The only place a leading slash is added: the string sent to Wings. */
    public function daemon(string $relative): string
    {
        return '/'.$relative;
    }
}
