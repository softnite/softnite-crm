<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database:
 *   tenants.billing_pincode   the Admin's full address is set by the Master Admin (used on Softnite's GST bills)
 *   tenants.logo_path         the Admin's logo (set by the Master Admin), shown everywhere for that Admin and its people
 *   trusted_devices           "Trust this computer for 30 days": a computer stays logged in and skips the 2-step code
 *   users.two_factor_*        2-step verification for Master Admin users (Admin users have it in their own database)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('billing_pincode', 6)->nullable();
            $table->string('logo_path')->nullable();
        });

        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();   // sha256 of the cookie value; the cookie itself is never stored
            $table->string('scope', 40);                   // "central" or "tenant:{admin code}" — which database the user is in
            $table->unsignedBigInteger('user_id');
            $table->string('device', 200)->nullable();     // browser name, to show in My account
            $table->string('ip', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['scope', 'user_id']);
        });

        if (! Schema::hasColumn('users', 'two_factor_secret')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('two_factor_secret')->nullable();
                $table->text('two_factor_recovery_codes')->nullable();
                $table->timestamp('two_factor_confirmed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['billing_pincode', 'logo_path']);
        });
    }
};
