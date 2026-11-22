<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database:
 *   leads           what the agent writes for a qualified lead: second phone, address, product
 *   quality_scores  direction of the call: incoming calls have "call missing" in place of "following the script"
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('phone_2', 15)->nullable()->after('phone');
            $table->string('address', 500)->nullable()->after('city');
            $table->string('product', 500)->nullable()->after('address');
        });
        Schema::table('quality_scores', fn (Blueprint $table) => $table->string('direction', 3)->default('out')->after('call_log_id'));
    }

    public function down(): void
    {
        Schema::table('quality_scores', fn (Blueprint $table) => $table->dropColumn('direction'));
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn(['phone_2', 'address', 'product']));
    }
};
