<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — how the call center is organised.
 *
 *   groups            a team of agents (Sales, Support …)
 *   virtual_numbers   numbers given by the operator; an incoming call on a number goes to its group
 *   campaigns         a calling job ("Diwali offer to old customers") with a script and Q&A per language
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('group_user', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['group_id', 'user_id']);
        });

        Schema::create('virtual_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 15)->unique();
            $table->string('label', 80)->nullable();                     // "Main incoming", "Facebook ads"
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete(); // leads go to agents of this group
            $table->text('description')->nullable();
            $table->string('status', 10)->default('active');             // active | paused | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('campaign_scripts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('language', 5);                               // hi, en, ta …
            $table->text('script');                                      // what the agent says
            $table->json('qa')->nullable();                              // [{"q": "…", "a": "…"}]
            $table->timestamps();
            $table->unique(['campaign_id', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_scripts');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('virtual_numbers');
        Schema::dropIfExists('group_user');
        Schema::dropIfExists('groups');
    }
};
