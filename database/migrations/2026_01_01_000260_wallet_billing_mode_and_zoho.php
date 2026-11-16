<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database:
 *   tenants.billing_mode   wallet  = everything is paid from the prepaid wallet (agents' monthly fee, call minutes,
 *                                    video); "valid till" is not used. GST is billed once, on each wallet recharge.
 *                          invoice = the older way: a renewal GST bill for the plan, "valid till" applies.
 *   wallet_invoices.zoho_* every Softnite GST bill is copied to Softnite's own Zoho Books (SoftniteZoho).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('billing_mode', 10)->default('wallet');
        });
        Schema::table('wallet_invoices', function (Blueprint $table) {
            $table->string('zoho_invoice_id', 40)->nullable();
            $table->string('zoho_payment_id', 40)->nullable();
            $table->string('zoho_status', 10)->nullable();   // sent | paid | void | failed
            $table->string('zoho_error', 300)->nullable();
            $table->timestamp('zoho_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_invoices', function (Blueprint $table) {
            $table->dropColumn(['zoho_invoice_id', 'zoho_payment_id', 'zoho_status', 'zoho_error', 'zoho_at']);
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('billing_mode');
        });
    }
};
