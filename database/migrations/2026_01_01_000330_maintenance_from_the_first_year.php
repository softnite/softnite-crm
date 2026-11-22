<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database: the first year of maintenance is paid too.
 *   tenants.maintenance_grace_until   time to pay the first bill; used only while nothing was paid yet
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->date('maintenance_grace_until')->nullable()->after('maintenance_until'));
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('maintenance_grace_until'));
    }
};
