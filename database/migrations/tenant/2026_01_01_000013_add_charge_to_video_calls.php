<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin database — what a video call cost (taken from the Admin's wallet when the call ends). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_calls', function (Blueprint $table) {
            $table->unsignedInteger('charged_minutes')->default(0)->after('recording_bytes');
            $table->decimal('charged_amount', 10, 2)->default(0)->after('charged_minutes');
            $table->string('end_reason', 20)->nullable()->after('charged_amount'); // e.g. "wallet" = balance used up
        });
    }

    public function down(): void
    {
        Schema::table('video_calls', function (Blueprint $table) {
            $table->dropColumn(['charged_minutes', 'charged_amount', 'end_reason']);
        });
    }
};
