<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Database\Factories\AiConnectionFactory;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;

/**
 * One user's connection to one AI provider.
 * Credentials are encrypted at rest and hidden from serialization; never expose them.
 *
 * @property int $id
 * @property int $user_id
 * @property ProviderType $provider
 * @property AuthType $auth_type
 * @property array<string, mixed> $credentials
 * @property string|null $base_url
 * @property string|null $default_model
 * @property bool $is_default
 */
class AiConnection extends Model
{
    /** @use HasFactory<AiConnectionFactory> */
    use HasFactory;

    protected $table = 'minepilot_ai_connections';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @var list<string> */
    protected $hidden = ['credentials'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'provider' => ProviderType::class,
            'auth_type' => AuthType::class,
            'credentials' => 'encrypted:array',
            'is_default' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    protected static function newFactory(): AiConnectionFactory
    {
        return AiConnectionFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
