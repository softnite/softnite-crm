<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — people and settings.
 *
 * users.role:        admin | sub_admin | agent
 * users.agent_kind:  human | ai   (an AI voice agent is just another agent; AI calling comes later)
 * users.status:      available | break | offline   (the agent's Available / Break button)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 150)->nullable()->unique();
            $table->string('agent_code', 30)->nullable()->unique();   // login ID for agents, e.g. SN-A001
            $table->string('password');
            $table->string('role', 12)->default('agent')->index();
            $table->string('agent_kind', 8)->default('human');
            $table->json('languages')->nullable();                    // ["hi","en","ta"]
            $table->string('phone_1', 15)->nullable();                // the operator rings these numbers
            $table->string('phone_2', 15)->nullable();
            $table->boolean('takes_incoming')->default(true);
            $table->boolean('takes_outgoing')->default(true);
            $table->string('locale', 5)->default('en');               // app language for this person
            $table->string('status', 10)->default('offline');
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value')->nullable();
        });

        // Who did what — especially every time someone sees a customer's full mobile number.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('users');
    }
};
