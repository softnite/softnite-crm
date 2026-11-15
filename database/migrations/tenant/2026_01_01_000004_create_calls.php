<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — calls, as reported by the operator's webhooks.
 *
 *   call_logs       one row per call (call_id from the operator); filled step by step: dial → attended → post
 *   call_events     every raw webhook we received, for checking problems later
 *   quality_scores  supervisor's score of a recorded call: 5 points × 20 marks = 100
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_logs', function (Blueprint $table) {
            $table->id();
            $table->string('operator', 20)->default('vi');
            $table->string('call_id', 80)->unique();
            $table->string('direction', 4)->default('in');             // in | out
            $table->string('last_event', 10);                          // dial | attended | post | missed
            $table->string('dni', 15)->nullable();                     // our virtual number
            $table->string('cli', 15)->nullable()->index();            // customer number (never shown to agents)
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('agent_name', 120)->nullable();
            $table->string('agent_number', 15)->nullable();
            $table->string('dtmf', 10)->nullable();                    // IVR key pressed
            $table->string('dial_status', 30)->nullable();             // Success, Agent Busy, No Answer …
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('agent_started_at')->nullable();
            $table->timestamp('agent_ended_at')->nullable();
            $table->unsignedInteger('total_seconds')->default(0);
            $table->unsignedInteger('talk_seconds')->default(0);
            $table->string('recording_url', 500)->nullable();
            $table->boolean('is_missed')->default(false)->index();
            $table->timestamp('called_back_at')->nullable();           // a missed call was returned
            $table->timestamps();
            $table->index(['agent_id', 'started_at']);
        });

        Schema::create('call_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event', 10);
            $table->json('payload');
            $table->string('ip', 45)->nullable();
            $table->timestamp('received_at')->useCurrent();
        });

        Schema::create('quality_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('scored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('marks');                                     // {"opening": 18, "script": 15, …}
            $table->unsignedTinyInteger('total');                      // out of 100
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_scores');
        Schema::dropIfExists('call_events');
        Schema::dropIfExists('call_logs');
    }
};
