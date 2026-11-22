<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database: numbers are given by the Master Admin (App\Services\Numbers\NumberAssigner keeps this copy right).
 *   virtual_numbers.direction    in | out
 *   virtual_numbers.released_at  set when the Master Admin takes the number back (the row stays for old calls)
 *   number_user                  which agents use which numbers
 * Numbers typed by the Admin before this change are put into Softnite's list as assigned to this Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('virtual_numbers', function (Blueprint $table) {
            $table->string('direction', 3)->default('in')->after('number');
            $table->timestamp('released_at')->nullable()->after('is_active');
        });

        Schema::create('number_user', function (Blueprint $table) {
            $table->foreignId('virtual_number_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['virtual_number_id', 'user_id']);
        });

        $central = DB::connection(config('tenancy.database.central_connection'));
        foreach (DB::table('virtual_numbers')->get() as $row) {
            if ($central->table('phone_numbers')->where('number', $row->number)->exists()) {
                DB::table('virtual_numbers')
                    ->where('id', $row->id)
                    ->update(['is_active' => false, 'released_at' => now()]);

                continue;
            }
            $central->table('phone_numbers')->insert([
                'number' => $row->number,
                'direction' => 'in',
                'remark' => $row->label,
                'is_active' => true,
                'tenant_id' => tenant('id'),
                'assigned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('number_user');
        Schema::table('virtual_numbers', fn (Blueprint $table) => $table->dropColumn(['direction', 'released_at']));
    }
};
