<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — Phase 1B.
 *
 *   partners          client companies the call center works for (they get a partner login)
 *   tickets           service requests from partners ("start a new campaign", "add 2 agents" …) + replies
 *   salary_profiles   an agent's salary, PF / ESI / PT / TDS settings and bank account
 *   advances          money given to an agent, recovered in the next salary slip
 *   payslips          one salary slip per agent per month
 *   invoices          bills to partners (GST)
 *   documents         files: TDS certificates, KYC, agreements — for an agent or a partner
 *   site_pages        the Admin's public website pages (simple CMS)
 *   signups           "join as agent / partner" forms from the website, waiting for approval
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('contact_person', 120)->nullable();
            $table->string('mobile', 15)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('gstin', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('state', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->after('agent_code')->constrained()->nullOnDelete();
        });
        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->after('group_id')->constrained()->nullOnDelete();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 200);
            $table->string('category', 30)->default('general');    // new_campaign | agents | leads | report | billing | general
            $table->string('priority', 10)->default('normal');     // low | normal | high
            $table->string('status', 12)->default('open')->index(); // open | in_progress | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ticket_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('salary_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('monthly_salary', 10, 2)->default(0);
            $table->boolean('pf')->default(false);
            $table->boolean('esi')->default(false);
            $table->boolean('pt')->default(false);
            $table->decimal('tds_percent', 5, 2)->default(0);
            $table->string('pan', 10)->nullable();
            $table->string('bank_name', 80)->nullable();
            $table->text('account_number')->nullable();              // stored encrypted
            $table->string('ifsc', 11)->nullable();
            $table->timestamps();
        });

        Schema::create('advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('amount', 10, 2);
            $table->string('note', 200)->nullable();
            $table->foreignId('payslip_id')->nullable();               // set when recovered in a salary slip
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);                                // 2026-11
            $table->unsignedTinyInteger('days_in_month');
            $table->unsignedTinyInteger('absent_days')->default(0);
            $table->decimal('payable_days', 5, 1);
            $table->decimal('monthly_salary', 10, 2);
            $table->decimal('gross', 10, 2);
            $table->decimal('pf', 10, 2)->default(0);
            $table->decimal('esi', 10, 2)->default(0);
            $table->decimal('pt', 10, 2)->default(0);
            $table->decimal('tds', 10, 2)->default(0);
            $table->decimal('advance', 10, 2)->default(0);
            $table->decimal('net', 10, 2);
            $table->string('status', 8)->default('draft');            // draft | paid
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_ref', 60)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'month']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30)->unique();                    // SN/26-27/0001
            $table->date('date');
            $table->string('period', 60)->nullable();                  // "November 2026"
            $table->json('items');                                     // [{description, qty, rate}]
            $table->decimal('subtotal', 12, 2);
            $table->decimal('gst_percent', 5, 2)->default(18);
            $table->decimal('gst_amount', 12, 2);
            $table->decimal('total', 12, 2);
            $table->string('status', 8)->default('unpaid');           // unpaid | paid
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 10);                          // user | partner
            $table->unsignedBigInteger('owner_id');
            $table->string('type', 20);                                // tds_certificate | kyc | agreement | other
            $table->string('title', 150);
            $table->string('period', 20)->nullable();                  // e.g. "2026-27 Q2"
            $table->string('path', 255);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['owner_type', 'owner_id']);
        });

        Schema::create('site_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();                      // home, services, about, contact
            $table->string('title', 150);
            $table->text('body')->nullable();                          // plain text with blank lines between paragraphs
            $table->boolean('is_published')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('signups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);                                // agent | partner
            $table->string('name', 120);
            $table->string('mobile', 15);
            $table->string('email', 150)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('company', 150)->nullable();
            $table->json('languages')->nullable();
            $table->text('message')->nullable();
            $table->string('status', 10)->default('new')->index();    // new | approved | rejected
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signups');
        Schema::dropIfExists('site_pages');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('advances');
        Schema::dropIfExists('salary_profiles');
        Schema::dropIfExists('ticket_replies');
        Schema::dropIfExists('tickets');
        Schema::table('campaigns', fn (Blueprint $t) => $t->dropConstrainedForeignId('partner_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('partner_id'));
        Schema::dropIfExists('partners');
    }
};
