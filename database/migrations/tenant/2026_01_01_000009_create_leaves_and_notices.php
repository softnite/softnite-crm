<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — Phase 3:
 *   leave_requests  an agent asks for leave, a manager approves or rejects it.
 *                   Approved paid leave shows as "L" in attendance (paid); unpaid leave as "U" (not paid).
 *   notices         a message from a manager to all agents or to one group, shown in the agent app.
 *   notice_reads    who has seen which notice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('kind', 10)->default('paid');        // paid | unpaid
            $table->string('reason', 500);
            $table->string('status', 10)->default('pending');   // pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 300)->nullable();            // manager's reply
            $table->timestamps();
            $table->index(['user_id', 'from_date']);
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('body');
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete(); // empty = all agents
            $table->boolean('is_important')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notice_reads', function (Blueprint $table) {
            $table->foreignId('notice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->primary(['notice_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_reads');
        Schema::dropIfExists('notices');
        Schema::dropIfExists('leave_requests');
    }
};
