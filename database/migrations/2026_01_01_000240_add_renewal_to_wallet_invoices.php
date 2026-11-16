<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database — Softnite's GST bills now have two kinds:
 *   wallet    wallet recharge: when paid, the taxable amount goes into the wallet
 *   renewal   package renewal: when paid, the Admin's "valid till" moves forward by the months on the bill
 *             (price = package price per agent per month × seats × months, unless the Master Admin typed an amount)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_invoices', function (Blueprint $table) {
            $table->string('kind', 10)->default('wallet')->after('invoice_date');
            $table->unsignedBigInteger('package_id')->nullable()->after('kind');
            $table->string('package_name', 60)->nullable()->after('package_id');
            $table->unsignedSmallInteger('months')->nullable()->after('package_name');
            $table->unsignedInteger('seats')->nullable()->after('months');
            $table->date('period_from')->nullable()->after('seats');
            $table->date('period_to')->nullable()->after('period_from');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_invoices', function (Blueprint $table) {
            $table->dropColumn(['kind', 'package_id', 'package_name', 'months', 'seats', 'period_from', 'period_to']);
        });
    }
};
