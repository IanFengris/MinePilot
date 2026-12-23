<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('minepilot_egg_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('egg_id')->unique();
            $table->string('software', 32);
            $table->string('edition', 8);
            $table->boolean('enabled')->default(false);
            $table->boolean('detected_automatically');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minepilot_egg_mappings');
    }
};
