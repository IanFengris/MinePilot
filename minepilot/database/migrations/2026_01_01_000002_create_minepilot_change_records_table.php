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
        Schema::create('minepilot_change_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedInteger('server_id');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('plan_hash', 64);
            $table->unsignedInteger('step_index');
            $table->string('step_type', 32);
            $table->string('target_path', 1024)->nullable();
            $table->string('summary', 500);
            $table->string('status', 24); // applied, failed, rolled_back, verification_pending
            $table->uuid('backup_uuid')->nullable();
            $table->string('after_sha256', 64)->nullable();
            $table->text('error')->nullable();
            $table->uuid('execution_id');
            $table->uuid('conversation_id')->nullable();
            $table->timestamps();

            // Idempotency key: a step of one execution runs at most once. The execution id (not the plan hash) is used so identical plans on different servers never collide.
            $table->unique(['execution_id', 'step_index']);
            $table->index('plan_hash');
            $table->index(['server_id', 'created_at']);
            $table->index('execution_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minepilot_change_records');
    }
};
