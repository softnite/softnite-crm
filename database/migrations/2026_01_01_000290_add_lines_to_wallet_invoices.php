<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database — Softnite's bills:
 *   lines       what the bill is made of: [{"label": "Growth plan", "detail": "5 human agents × 3 months", "amount": 7500}, …]
 *   due_date    an unpaid bill after this date is shown as overdue
 *   emailed_at  last time the bill was emailed to the Admin
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_invoices', function (Blueprint $table) {
            $table->json('lines')->nullable()->after('period_to');
            $table->date('due_date')->nullable()->after('invoice_date');
            $table->timestamp('emailed_at')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_invoices', fn (Blueprint $table) => $table->dropColumn(['lines', 'due_date', 'emailed_at']));
    }
};
