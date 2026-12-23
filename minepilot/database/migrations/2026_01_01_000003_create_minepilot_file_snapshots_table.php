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
        Schema::create('minepilot_file_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_record_id')
                ->constrained('minepilot_change_records')
                ->cascadeOnDelete();
            $table->unsignedInteger('server_id');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->string('path', 1024);
            $table->string('disk_path', 1024);
            $table->string('sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->boolean('existed');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minepilot_file_snapshots');
    }
};
