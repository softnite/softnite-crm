<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database — online payments (Razorpay) an Admin made to fill the wallet.
 *   status: created (order made, not paid yet) → paid (money added to the wallet) or failed
 * The wallet is credited only once per payment (wallet_transactions ref = the Razorpay order id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);                       // ₹ added to the wallet
            $table->string('razorpay_order_id', 40)->unique();
            $table->string('razorpay_payment_id', 40)->nullable();
            $table->string('status', 10)->default('created');
            $table->string('paid_by', 150)->nullable();             // name of the Admin user who paid
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_payments');
    }
};
