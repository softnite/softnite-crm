<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — accounts:
 *   users.weekly_off    the agent's weekly off days (1 = Monday … 7 = Sunday); empty = Sunday
 *   agent_holidays      a holiday given to one agent (holidays = the office is closed for everybody)
 *   remittances         a payment a partner says it made; the Admin answers Received / Not received
 *   tds_certificates    uploaded by a partner; the Admin accepts or rejects
 *   documents           now with month and year, for agents' and partners' accounts
 *   payslips.is_manual  deductions typed by hand stay as typed when slips are made again
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->json('weekly_off')->nullable());

        Schema::create('agent_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['user_id', 'date']);
        });

        Schema::create('remittances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('transaction_id', 60);
            $table->string('mode', 20); // App\Models\Remittance::MODES
            $table->date('paid_on');
            $table->string('slip_path')->nullable();
            $table->string('remark', 500)->nullable();
            $table->string('status', 14)->default('open')->index(); // open | received | not_received
            $table->string('admin_remark', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tds_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->string('path');
            $table->string('remark', 500)->nullable();
            $table->string('status', 10)->default('open')->index(); // open | accepted | rejected
            $table->string('admin_remark', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedTinyInteger('month')->nullable()->after('period');
            $table->unsignedSmallInteger('year')->nullable()->after('month');
        });

        Schema::table('payslips', fn (Blueprint $table) => $table->boolean('is_manual')->default(false)->after('status'));
    }

    public function down(): void
    {
        Schema::table('payslips', fn (Blueprint $table) => $table->dropColumn('is_manual'));
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn(['month', 'year']));
        Schema::dropIfExists('tds_certificates');
        Schema::dropIfExists('remittances');
        Schema::dropIfExists('agent_holidays');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('weekly_off'));
    }
};
