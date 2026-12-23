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
        Schema::table('minepilot_file_snapshots', function (Blueprint $table) {
            $table->string('after_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('minepilot_file_snapshots', function (Blueprint $table) {
            $table->dropColumn('after_sha256');
        });
    }
};
