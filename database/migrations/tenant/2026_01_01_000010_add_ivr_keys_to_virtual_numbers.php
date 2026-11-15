<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — Phase 3: IVR keys per virtual number.
 *   ivr_keys = [{"key": "1", "label": "Sales", "campaign_id": 3, "language": "hi"}, …]
 * The operator plays the IVR and sends us the key the caller pressed (dtmf). We use it to put the new
 * caller in the right campaign and language, so call-backs for missed calls go to the right agent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('virtual_numbers', function (Blueprint $table) {
            $table->json('ivr_keys')->nullable()->after('group_id');
        });
    }

    public function down(): void
    {
        Schema::table('virtual_numbers', function (Blueprint $table) {
            $table->dropColumn('ivr_keys');
        });
    }
};
