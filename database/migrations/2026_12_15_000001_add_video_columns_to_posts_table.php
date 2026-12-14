<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            if (! Schema::hasColumn('posts', 'video_path')) {
                $table->string('video_path')->nullable()->after('image_path');
            }
            if (! Schema::hasColumn('posts', 'video_mime_type')) {
                $table->string('video_mime_type', 100)->nullable()->after('video_path');
            }
            if (! Schema::hasColumn('posts', 'video_size')) {
                $table->unsignedBigInteger('video_size')->nullable()->after('video_mime_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('posts', 'video_path') ? 'video_path' : null,
                Schema::hasColumn('posts', 'video_mime_type') ? 'video_mime_type' : null,
                Schema::hasColumn('posts', 'video_size') ? 'video_size' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
