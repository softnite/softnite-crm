<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — Phase 4: video calls between agents and managers, straight browser to browser (WebRTC).
 * The server only passes the two "connection notes" (offer / answer) between the browsers, and keeps the
 * manager-side recording for crm.video.keep_days days (90).
 *   status: ringing → active → ended   (or missed / declined)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('callee_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 10)->default('ringing');
            $table->longText('offer');
            $table->longText('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('recording_path')->nullable();
            $table->unsignedInteger('recording_chunks')->default(0);
            $table->unsignedBigInteger('recording_bytes')->default(0);
            $table->timestamps();
            $table->index(['callee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_calls');
    }
};
