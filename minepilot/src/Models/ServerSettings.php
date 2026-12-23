<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Database\Factories\ServerSettingsFactory;

/**
 * Per-server backup and rollback settings. Created lazily from config defaults.
 *
 * @property int $server_id
 * @property int $snapshot_retention_days
 * @property int $snapshot_max_mb
 * @property bool $full_backup_before_major
 * @property bool $auto_rollback
 */
class ServerSettings extends Model
{
    /** @use HasFactory<ServerSettingsFactory> */
    use HasFactory;

    protected $table = 'minepilot_server_settings';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'snapshot_retention_days' => 'integer',
            'snapshot_max_mb' => 'integer',
            'full_backup_before_major' => 'boolean',
            'auto_rollback' => 'boolean',
        ];
    }

    protected static function newFactory(): ServerSettingsFactory
    {
        return ServerSettingsFactory::new();
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
