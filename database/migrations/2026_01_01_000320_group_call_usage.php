<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central database: minutes of group video calls per Admin and month (every person counts), for the LiveKit plan's limit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_call_usage', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->char('month', 7); // 2026-11
            $table->unsignedInteger('person_minutes')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_call_usage');
    }
};
