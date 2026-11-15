<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — leads (people to call) and everything that happened to them.
 *
 * leads.status:  new | qualified | reschedule | not_interested | feedback | not_connected | not_answered
 *                | missed_call (a missed incoming call waiting for a call back)
 * The full phone / email are stored, but agents only ever see them masked (98XXXXX210).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('phone', 15)->index();                      // 10 digits, no +91
            $table->string('email', 150)->nullable();
            $table->string('state', 60)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('language', 5)->nullable();                 // decides which agent gets the lead
            $table->string('source', 20)->default('excel');            // excel | facebook | incoming | manual
            $table->string('source_ref', 100)->nullable();             // Facebook lead id, file name …
            $table->string('status', 16)->default('new')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reschedule_at')->nullable()->index();   // call back at this time (reminder)
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('last_called_at')->nullable();
            $table->boolean('is_dnd')->default(false);                 // on the Do-Not-Disturb list: never called
            $table->boolean('is_invalid')->default(false);             // not a valid Indian mobile number
            $table->json('extra')->nullable();                         // any other columns from Excel / Facebook form
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['assigned_to', 'status']);
        });

        Schema::create('lead_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);                                // assigned | transferred | outcome | call | note
            $table->string('outcome', 16)->nullable();
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('dnd_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 15)->unique();
            $table->string('reason', 120)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('lead_imports', function (Blueprint $table) {
            $table->id();
            $table->string('file_name', 200);
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('duplicates')->default(0);
            $table->unsignedInteger('dnd')->default(0);
            $table->unsignedInteger('invalid')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_imports');
        Schema::dropIfExists('dnd_numbers');
        Schema::dropIfExists('lead_activities');
        Schema::dropIfExists('leads');
    }
};
