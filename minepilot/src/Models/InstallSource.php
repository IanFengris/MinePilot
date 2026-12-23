<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Database\Factories\InstallSourceFactory;

/**
 * Admin toggle (and optional API key) for one content download source.
 *
 * @property string $key
 * @property bool $enabled
 * @property string|null $api_key
 */
class InstallSource extends Model
{
    /** @use HasFactory<InstallSourceFactory> */
    use HasFactory;

    protected $table = 'minepilot_install_sources';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @var list<string> */
    protected $hidden = ['api_key'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'api_key' => 'encrypted',
        ];
    }

    protected static function newFactory(): InstallSourceFactory
    {
        return InstallSourceFactory::new();
    }
}
