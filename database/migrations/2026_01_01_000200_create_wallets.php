<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database — prepaid wallet of each Admin, used for paid services (first one: video calls per minute).
 *   tenants.wallet_balance          money left (₹)
 *   tenants.video_enabled           Master Admin switches video calls on for this Admin
 *   tenants.video_rate_per_minute   ₹ taken from the wallet for every started minute of a video call
 *   wallet_transactions             every credit (money added by Master) and debit (usage), with the balance after it
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->decimal('wallet_balance', 12, 2)->default(0);
            $table->boolean('video_enabled')->default(false);
            $table->decimal('video_rate_per_minute', 8, 2)->default(0);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->string('type', 6);                 // credit | debit
            $table->decimal('amount', 12, 2);          // always positive
            $table->decimal('balance_after', 12, 2);
            $table->string('reason', 20);              // top_up | adjustment | video_call
            $table->string('ref', 40)->nullable();     // e.g. "video:15" — one charge per call
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable(); // Master Admin user for credits
            $table->timestamps();
            $table->unique(['tenant_id', 'reason', 'ref']);
            $table->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['wallet_balance', 'video_enabled', 'video_rate_per_minute']);
        });
    }
};
