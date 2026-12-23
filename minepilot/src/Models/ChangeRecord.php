<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Models;

use App\Models\Server;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Database\Factories\ChangeRecordFactory;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\StepType;

/**
 * Permanent audit entry for one applied (or failed) plan step.
 * unique(execution_id, step_index) is the idempotency key for re-running a plan.
 *
 * @property int $id
 * @property string $uuid
 * @property int $server_id
 * @property string $plan_hash
 * @property int $step_index
 * @property ChangeStatus $status
 * @property StepType $step_type
 * @property string|null $target_path
 * @property string $summary
 * @property string|null $backup_uuid
 * @property string|null $after_sha256
 * @property Carbon|null $created_at
 * @property-read bool|null $snapshots_exists only when loaded with withExists('snapshots')
 */
class ChangeRecord extends Model
{
    /** @use HasFactory<ChangeRecordFactory> */
    use HasFactory;

    protected $table = 'minepilot_change_records';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ChangeStatus::class,
            'step_type' => StepType::class,
            'step_index' => 'integer',
        ];
    }

    /**
     * Encrypted at rest: it can hold a console command or a path. Not an "encrypted" cast, because that throws
     * after the APP_KEY was replaced and would break the whole history page.
     *
     * @return Attribute<string, string>
     */
    protected function summary(): Attribute
    {
        return Attribute::make(
            get: static function (string $stored): string {
                try {
                    return Crypt::decryptString($stored);
                } catch (DecryptException) {
                    return __('minepilot::history.columns.summary_unreadable');
                }
            },
            set: static fn (string $summary): string => Crypt::encryptString($summary),
        );
    }

    protected static function newFactory(): ChangeRecordFactory
    {
        return ChangeRecordFactory::new();
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<FileSnapshot, $this> */
    public function snapshots(): HasMany
    {
        return $this->hasMany(FileSnapshot::class, 'change_record_id');
    }
}
