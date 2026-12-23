<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private const TABLE = 'minepilot_change_records';

    public function up(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->text('summary')->change();
        });

        // A row that is already encrypted is skipped, so an interrupted migration can run again.
        $this->rewrite(fn (string $summary): ?string => $this->decrypted($summary) === null ? Crypt::encryptString($summary) : null);
    }

    public function down(): void
    {
        $this->rewrite(fn (string $summary): ?string => $this->decrypted($summary));

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('summary', 500)->change();
        });
    }

    /** @param Closure(string): ?string $change returns the new text, or null to keep the row */
    private function rewrite(Closure $change): void
    {
        DB::table(self::TABLE)->select(['id', 'summary'])->chunkById(500, function ($rows) use ($change): void {
            foreach ($rows as $row) {
                $summary = $change((string) $row->summary);
                if ($summary !== null) {
                    DB::table(self::TABLE)->where('id', $row->id)->update(['summary' => $summary]);
                }
            }
        });
    }

    private function decrypted(string $summary): ?string
    {
        try {
            return Crypt::decryptString($summary);
        } catch (DecryptException) {
            return null;
        }
    }
};
