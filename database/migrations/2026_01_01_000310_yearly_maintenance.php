<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database: yearly maintenance, the only bill besides wallet recharges.
 *   wallet_invoices.kind        room for "maintenance"
 *   packages.maintenance_fee    ₹ per year before GST (0 = none)
 *   tenants.maintenance_until   paid till this day; after it the services stop until it is paid
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_invoices', fn (Blueprint $table) => $table->string('kind', 20)->default('wallet')->change());
        Schema::table('packages', fn (Blueprint $table) => $table->decimal('maintenance_fee', 12, 2)->default(0));
        Schema::table('tenants', fn (Blueprint $table) => $table->date('maintenance_until')->nullable()->after('expiry_date'));
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('maintenance_until'));
        Schema::table('packages', fn (Blueprint $table) => $table->dropColumn('maintenance_fee'));
    }
};
