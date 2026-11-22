<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database: group video calls (more than two people, through LiveKit).
 *   group_calls        one call
 *   group_call_users   who is invited, and when each person was in it
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('started_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('chat_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 80);
            $table->string('room', 80)->unique();
            $table->string('status', 10)->default('open'); // open | ended
            $table->timestamp('started_at')->nullable(); // the second person came in
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 10)->nullable(); // left | wallet | closed
            $table->unsignedInteger('charged_minutes')->default(0);
            $table->decimal('charged_amount', 10, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('group_call_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_call_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('last_seen_at')->nullable(); // the person's screen tells it every 20 seconds
            $table->timestamp('left_at')->nullable();
            $table->unsignedInteger('seconds')->default(0); // of earlier visits to the call
            $table->unique(['group_call_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_call_users');
        Schema::dropIfExists('group_calls');
    }
};
