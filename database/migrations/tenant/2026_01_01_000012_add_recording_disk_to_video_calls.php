<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — where a finished video call recording is kept:
 *   local  still on this server (being recorded, or R2 not set up)
 *   r2     moved to Cloudflare R2
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_calls', function (Blueprint $table) {
            $table->string('recording_disk', 10)->default('local')->after('recording_path');
        });
    }

    public function down(): void
    {
        Schema::table('video_calls', function (Blueprint $table) {
            $table->dropColumn('recording_disk');
        });
    }
};
