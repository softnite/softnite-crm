<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database — wallet recharge with a GST bill (same flow as the Softnite ERP VMS wallet):
 *   1. Admin asks to recharge ₹X → a GST bill from Softnite is made (unpaid): ₹X + GST
 *   2. a Razorpay payment link (and its QR) is made for the bill total
 *   3. paid (Razorpay webhook, "I have paid" check, or the page asking) → bill paid, ₹X goes into the wallet
 *
 *   platform_settings   Softnite's own settings set by the Master Admin (seller details for the bill, Razorpay keys)
 *   tenants.billing_*   the Admin's name / GSTIN / address / state printed on the bill
 *   wallet_invoices     the bills, numbered per financial year: SNC/26-27/0001
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->boolean('is_secret')->default(false); // stored encrypted, never sent back to the browser
            $table->timestamps();
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('billing_name', 150)->nullable();
            $table->string('billing_gstin', 15)->nullable();
            $table->string('billing_address', 300)->nullable();
            $table->string('billing_state', 60)->nullable();
            $table->decimal('wallet_alert_amount', 12, 2)->default(500); // below this the Admin sees a "low balance" strip
        });

        Schema::create('wallet_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->string('invoice_no', 30)->unique();
            $table->date('invoice_date');
            $table->string('status', 10)->default('unpaid');   // unpaid | paid | cancelled
            // Buyer as on the day of the bill (an old bill never changes)
            $table->string('company_name', 150);
            $table->string('gstin', 15)->nullable();
            $table->string('address', 300)->nullable();
            $table->string('state', 60)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('mobile', 15)->nullable();
            // Amounts: taxable = what goes into the wallet; GST on top
            $table->decimal('taxable', 12, 2);
            $table->decimal('gst_rate', 5, 2);
            $table->decimal('cgst', 12, 2)->default(0);
            $table->decimal('sgst', 12, 2)->default(0);
            $table->decimal('igst', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            // Payment
            $table->string('razorpay_link_id', 40)->nullable()->index();
            $table->string('razorpay_link_url', 255)->nullable();
            $table->string('razorpay_payment_id', 40)->nullable();
            $table->string('payment_method', 20)->nullable();   // razorpay | upi | bank | cash
            $table->string('payment_reference', 100)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('asked_by', 150)->nullable();         // who pressed Recharge
            $table->timestamps();
            $table->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_invoices');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['billing_name', 'billing_gstin', 'billing_address', 'billing_state', 'wallet_alert_amount']);
        });
        Schema::dropIfExists('platform_settings');
    }
};
