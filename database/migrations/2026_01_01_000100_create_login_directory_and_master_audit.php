<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database:
 *   login_directory   which Admin database a login (email or agent ID) belongs to — one login page for everyone
 *   master_audit_logs what Master Admin did (e.g. "logged in as Admin X") — never deleted
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_directory', function (Blueprint $table) {
            $table->id();
            $table->string('login', 150)->unique();       // lower-case email or agent ID
            $table->string('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('master_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();   // the Master Admin
            $table->string('tenant_id')->nullable();
            $table->string('action', 40);
            $table->text('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_audit_logs');
        Schema::dropIfExists('login_directory');
    }
};
