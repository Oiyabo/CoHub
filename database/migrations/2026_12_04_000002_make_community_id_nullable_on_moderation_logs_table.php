<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('moderation_logs') || ! Schema::hasColumn('moderation_logs', 'community_id')) {
            return;
        }

        Schema::table('moderation_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('community_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Biarkan tetap nullable agar log moderasi umum/platform tidak hilang saat rollback.
    }
};
