<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database: incoming calls.
 *   call_flows   what a caller hears and where the call goes: welcome → menu (keys) → department.
 *                "menu" is a tree, see App\Models\CallFlow.
 *   groups       a department: how its agents ring, and what happens when nobody answers
 *   call_logs    which department and language the caller chose
 * The old list "IVR keys" of a number becomes a call flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_flows', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('welcome_text', 1000)->nullable();
            $table->string('welcome_language', 5)->default('en');
            $table->string('welcome_audio')->nullable(); // recorded message, played instead of the text
            $table->json('menu')->nullable();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete(); // no menu, or no key pressed
            $table->json('hours')->nullable(); // {"mon": ["10:00","18:30"], "sun": null}; null = always open
            $table->string('closed_text', 1000)->nullable();
            $table->string('closed_audio')->nullable();
            $table->string('closed_action', 12)->default('callback'); // callback | voicemail
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('virtual_numbers', function (Blueprint $table) {
            $table->foreignId('call_flow_id')->nullable()->after('group_id')->constrained()->nullOnDelete();
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->string('ring_strategy', 12)->default('in_order'); // in_order | all | rotate
            $table->unsignedSmallInteger('ring_seconds')->default(20); // per agent
            $table->string('no_answer', 12)->default('callback'); // callback | voicemail | department
            $table->unsignedBigInteger('fallback_group_id')->nullable();
            $table->boolean('sticky_agent')->default(true); // a known caller first rings the agent they had
        });

        Schema::table('group_user', function (Blueprint $table) {
            $table->unsignedSmallInteger('position')->default(0); // ring order
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->after('agent_id')->constrained()->nullOnDelete();
            $table->string('language', 5)->nullable()->after('group_id');
        });

        $this->turnKeysIntoFlows();
        Schema::table('virtual_numbers', fn (Blueprint $table) => $table->dropColumn('ivr_keys'));
    }

    private function turnKeysIntoFlows(): void
    {
        foreach (DB::table('virtual_numbers')->whereNotNull('ivr_keys')->get() as $number) {
            $options = array_map(
                fn (array $key) => [
                    'key' => $key['key'],
                    'label' => $key['label'],
                    'language' => $key['language'] ?? null,
                    'say' => '',
                    'audio' => null,
                    'action' => 'department',
                    'group_id' => $number->group_id,
                    'campaign_id' => $key['campaign_id'] ?? null,
                    'menu' => null,
                ],
                json_decode($number->ivr_keys, true) ?: [],
            );
            $flowId = DB::table('call_flows')->insertGetId([
                'name' => mb_substr($number->label ?: $number->number, 0, 80),
                'group_id' => $number->group_id,
                'menu' => json_encode(['say' => '', 'audio' => null, 'options' => $options]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('virtual_numbers')
                ->where('id', $number->id)
                ->update(['call_flow_id' => $flowId]);
        }
    }

    public function down(): void
    {
        Schema::table('virtual_numbers', fn (Blueprint $table) => $table->json('ivr_keys')->nullable());
        Schema::table('call_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
            $table->dropColumn('language');
        });
        Schema::table('group_user', fn (Blueprint $table) => $table->dropColumn('position'));
        Schema::table(
            'groups',
            fn (Blueprint $table) => $table->dropColumn([
                'ring_strategy',
                'ring_seconds',
                'no_answer',
                'fallback_group_id',
                'sticky_agent',
            ]),
        );
        Schema::table('virtual_numbers', fn (Blueprint $table) => $table->dropConstrainedForeignId('call_flow_id'));
        Schema::dropIfExists('call_flows');
    }
};
