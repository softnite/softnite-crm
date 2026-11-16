<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — each agent's monthly fee, paid from the wallet (Services/Billing/AgentBilling):
 *   cycle_start / billed_until   the month already paid for this agent (starts the day the agent was added)
 *   monthly_fee                  what that month cost (used for day-wise money back)
 *   billing_hold                 the wallet could not pay the next month: the agent cannot log in until a recharge
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('cycle_start')->nullable();
            $table->date('billed_until')->nullable();
            $table->decimal('monthly_fee', 10, 2)->default(0);
            $table->boolean('billing_hold')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['cycle_start', 'billed_until', 'monthly_fee', 'billing_hold']);
        });
    }
};
