<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database — prices on a package (all set by the Master Admin):
 *   price_per_agent            ₹ per HUMAN agent per month   (renewal bill)
 *   price_per_ai_agent         ₹ per AI agent per month      (renewal bill)
 *   price_per_minute_human     ₹ per talk minute of a call handled by a human agent   (from the wallet)
 *   price_per_minute_ai        ₹ per talk minute of a call handled by an AI agent     (from the wallet)
 * tenants.minute_rate_human / minute_rate_ai: a different per-minute price for one Admin (empty = the package's).
 * wallet_invoices.ai_seats: AI agents on a renewal bill (seats = human agents).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->decimal('price_per_ai_agent', 10, 2)->default(0)->after('price_per_agent');
            $table->decimal('price_per_minute_human', 8, 2)->default(0)->after('price_per_ai_agent');
            $table->decimal('price_per_minute_ai', 8, 2)->default(0)->after('price_per_minute_human');
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->decimal('minute_rate_human', 8, 2)->nullable();
            $table->decimal('minute_rate_ai', 8, 2)->nullable();
        });
        Schema::table('wallet_invoices', function (Blueprint $table) {
            $table->unsignedInteger('ai_seats')->nullable()->after('seats');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_invoices', function (Blueprint $table) {
            $table->dropColumn('ai_seats');
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['minute_rate_human', 'minute_rate_ai']);
        });
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn(['price_per_ai_agent', 'price_per_minute_human', 'price_per_minute_ai']);
        });
    }
};
