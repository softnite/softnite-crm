<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — Phase 2: AI review of recorded calls.
 *   transcript (speech to text) → Claude scores the same 5 points × 20 as a supervisor, plus a short summary.
 * The supervisor's own score stays in quality_scores; the AI score is kept separately here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_call_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('pending');   // pending | done | failed | skipped
            $table->longText('transcript')->nullable();
            $table->string('language', 10)->nullable();          // language the speech-to-text detected
            $table->json('marks')->nullable();                   // {"opening": 16, …}
            $table->unsignedTinyInteger('total')->nullable();    // out of 100
            $table->text('summary')->nullable();                 // 2 lines for the supervisor
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_call_reviews');
    }
};
