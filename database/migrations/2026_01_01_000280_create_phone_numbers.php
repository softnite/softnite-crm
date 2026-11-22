<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database:
 *   phone_numbers   every mobile / virtual number Softnite owns. tenant_id = the Admin it is given to (null = free).
 *                   A number belongs to one Admin at a time; it can be deleted only while it is free.
 *   packages        numbers included in the plan, and the monthly price of every number above that (add-on)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 15)->unique();
            $table->string('direction', 3); // in = incoming calls | out = outgoing calls
            $table->string('operator', 40)->nullable();
            $table->string('remark', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('tenant_id')->nullable()->index();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants');
        });

        Schema::table('packages', function (Blueprint $table) {
            $table->unsignedInteger('included_incoming')->default(1)->after('max_agents');
            $table->unsignedInteger('included_outgoing')->default(1)->after('included_incoming');
            $table->decimal('price_extra_incoming', 10, 2)->default(0)->after('included_outgoing'); // ₹ per number per month
            $table->decimal('price_extra_outgoing', 10, 2)->default(0)->after('price_extra_incoming');
        });
        DB::table('packages')->update([
            'included_incoming' => DB::raw('max_numbers'),
            'included_outgoing' => DB::raw('max_numbers'),
        ]);
        Schema::table('packages', fn (Blueprint $table) => $table->dropColumn('max_numbers'));

        Schema::table('tenants', function (Blueprint $table) {
            $table->date('numbers_billed_until')->nullable()->after('expiry_date'); // wallet billing: extra numbers paid up to
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('numbers_billed_until'));
        Schema::table('packages', fn (Blueprint $table) => $table->unsignedInteger('max_numbers')->default(1));
        Schema::table(
            'packages',
            fn (Blueprint $table) => $table->dropColumn([
                'included_incoming',
                'included_outgoing',
                'price_extra_incoming',
                'price_extra_outgoing',
            ]),
        );
        Schema::dropIfExists('phone_numbers');
    }
};
