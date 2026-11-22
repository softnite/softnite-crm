<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database: the parts of a call, one row per agent who had it (App\Services\Calls\CallLegs).
 *   how = first      the operator put the call through to this agent
 *   how = transfer   another agent (transferred_by) gave the live call to this agent
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('agent_name', 120)->nullable();            // stays readable when the agent is deleted
            $table->string('agent_number', 15)->nullable();           // the phone the operator rang
            $table->string('how', 10)->default('first');              // first | transfer
            $table->foreignId('transferred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();                  // what the first agent told the next one
            $table->timestamp('started_at')->nullable();              // ringing / transferred at
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('held_at')->nullable();                 // on hold since (null = talking)
            $table->unsignedInteger('hold_seconds')->default(0);
            $table->unsignedInteger('talk_seconds')->default(0);      // answered → ended, without the hold time
            $table->timestamps();
            $table->index(['agent_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_legs');
    }
};
