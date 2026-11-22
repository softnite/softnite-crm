<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database: an Admin's own price for services paid from the wallet (empty = the price in Master → Paid services).
 *   price_group_video   ₹ per person and minute of a group video call
 *   price_recording     ₹ per minute of a recording, for each language
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->decimal('price_group_video', 8, 2)->nullable();
            $table->decimal('price_recording', 8, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['price_group_video', 'price_recording']));
    }
};
