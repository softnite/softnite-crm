<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — who employs an agent:
 *   users.payroll_by = admin     the Admin pays the agent and approves leave (normal)
 *                    = softnite  the agent is on Softnite's own payroll: leave and salary are handled by the
 *                                Master Admin; the Admin still sees the agent's calls and leads
 *   leave_requests.decided_by_name  who decided when it was not a user of this Admin (the Master Admin)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('payroll_by', 10)->default('admin')->after('role');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->string('decided_by_name', 150)->nullable()->after('decided_by');
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn('decided_by_name');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('payroll_by');
        });
    }
};
