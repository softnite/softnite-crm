<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database:
 *   agent_services     a kind of agent work: name, grade, price (₹ per month)
 *   partner_services   an agent service sold to partners at its own price
 *   users              agent details (address, Aadhaar …), the agent's service, the partner the agent works for
 *                      (partner_id), and the menus a sub-admin may open
 *   partners           code, PIN, PAN; partner_service = the services a partner has
 *   virtual_numbers    a number is with one agent or one partner
 *   signups            registrations from the website: status, remark, next follow-up
 */
return new class extends Migration
{
    private const OLD_SUB_ADMIN_MENUS = [
        'leads',
        'calls',
        'campaigns',
        'tickets',
        'chat',
        'leaves',
        'notices',
        'video',
        'agents',
        'departments',
        'call_flows',
        'numbers',
        'report_calls',
        'report_quality',
        'report_productivity',
        'report_attendance',
    ];

    public function up(): void
    {
        Schema::create('agent_services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('grade', 30);
            $table->decimal('price', 10, 2);
            $table->timestamps();
            $table->unique(['name', 'grade']);
        });

        Schema::create('partner_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_service_id')->constrained()->restrictOnDelete();
            $table->decimal('price', 10, 2);
            $table->timestamps();
        });

        Schema::create('partner_service', function (Blueprint $table) {
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_service_id')->constrained()->restrictOnDelete();
            $table->primary(['partner_id', 'partner_service_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('agent_service_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('mobile', 15)->nullable(); // the person's own number (phone_1 / 2 ring for calls)
            $table->text('address')->nullable();
            $table->string('pincode', 6)->nullable();
            $table->string('state', 60)->nullable();
            $table->text('aadhaar')->nullable(); // stored encrypted
            $table->string('photo_path')->nullable();
            $table->json('menus')->nullable(); // sub-admin: keys of App\Support\Menus
        });
        DB::table('users')
            ->where('role', 'sub_admin')
            ->update(['menus' => json_encode(self::OLD_SUB_ADMIN_MENUS)]);

        Schema::table('partners', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->unique()->after('id');
            $table->string('pincode', 6)->nullable()->after('address');
            $table->string('pan', 10)->nullable()->after('gstin');
        });
        foreach (DB::table('partners')->orderBy('id')->pluck('id') as $id) {
            DB::table('partners')
                ->where('id', $id)
                ->update(['code' => 'P'.str_pad((string) $id, 3, '0', STR_PAD_LEFT)]);
        }

        Schema::table(
            'virtual_numbers',
            fn (Blueprint $table) => $table->foreignId('partner_id')->nullable()->after('group_id')->constrained()->nullOnDelete(),
        );

        Schema::table('signups', function (Blueprint $table) {
            $table->string('status', 12)->default('open')->change();
            $table->text('address')->nullable()->after('city');
            $table->string('state', 60)->nullable()->after('address');
            $table->unsignedSmallInteger('agents_needed')->nullable()->after('company');
            $table->string('experience', 100)->nullable()->after('agents_needed');
            $table->string('remark', 1000)->nullable()->after('status');
            $table->timestamp('follow_up_at')->nullable()->after('remark');
            $table->timestamp('status_at')->nullable()->after('follow_up_at');
        });
        DB::table('signups')
            ->where('status', 'new')
            ->update(['status' => 'open']);
        DB::table('signups')
            ->where('status', 'rejected')
            ->update(['status' => 'cancelled']);
        DB::table('signups')
            ->where('status', 'approved')
            ->where('type', 'agent')
            ->update(['status' => 'joined']);
        DB::table('signups')
            ->where('status', 'approved')
            ->update(['status' => 'registered']);
    }

    public function down(): void
    {
        Schema::table(
            'signups',
            fn (Blueprint $table) => $table->dropColumn([
                'address',
                'state',
                'agents_needed',
                'experience',
                'remark',
                'follow_up_at',
                'status_at',
            ]),
        );
        Schema::table('virtual_numbers', fn (Blueprint $table) => $table->dropConstrainedForeignId('partner_id'));
        Schema::table('partners', fn (Blueprint $table) => $table->dropColumn(['code', 'pincode', 'pan']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_service_id');
            $table->dropColumn(['mobile', 'address', 'pincode', 'state', 'aadhaar', 'photo_path', 'menus']);
        });
        Schema::dropIfExists('partner_service');
        Schema::dropIfExists('partner_services');
        Schema::dropIfExists('agent_services');
    }
};
