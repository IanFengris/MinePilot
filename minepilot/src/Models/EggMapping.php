<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Models;

use App\Models\Egg;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Database\Factories\EggMappingFactory;
use MinePilot\Enums\Edition;
use MinePilot\Enums\ServerSoftware;

/**
 * Maps a Pelican egg to Minecraft software. Disabled mappings hide the AI page.
 *
 * @property int $egg_id
 * @property ServerSoftware $software
 * @property Edition $edition
 * @property bool $enabled
 * @property bool $detected_automatically
 */
class EggMapping extends Model
{
    /** @use HasFactory<EggMappingFactory> */
    use HasFactory;

    protected $table = 'minepilot_egg_mappings';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'software' => ServerSoftware::class,
            'edition' => Edition::class,
            'enabled' => 'boolean',
            'detected_automatically' => 'boolean',
        ];
    }

    protected static function newFactory(): EggMappingFactory
    {
        return EggMappingFactory::new();
    }

    /** @return BelongsTo<Egg, $this> */
    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class);
    }
}
