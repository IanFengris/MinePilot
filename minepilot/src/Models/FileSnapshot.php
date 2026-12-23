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
use Database\Factories\FileSnapshotFactory;

/**
 * Pointer to a pre-change copy of a file stored on the local disk.
 *
 * @property int $id
 * @property string $path
 * @property string $disk_path
 * @property string $sha256
 * @property bool $existed
 * @property string|null $after_sha256 sha256 known to be here (change not started, or left by a rollback), ABSENT = no file, null = not known
 */
class FileSnapshot extends Model
{
    /** @use HasFactory<FileSnapshotFactory> */
    use HasFactory;

    /** Value of after_sha256 when the file does not exist afterwards. */
    public const ABSENT = '';

    protected $table = 'minepilot_file_snapshots';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'existed' => 'boolean',
            'size_bytes' => 'integer',
        ];
    }

    protected static function newFactory(): FileSnapshotFactory
    {
        return FileSnapshotFactory::new();
    }

    /** @return BelongsTo<ChangeRecord, $this> */
    public function changeRecord(): BelongsTo
    {
        return $this->belongsTo(ChangeRecord::class, 'change_record_id');
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
