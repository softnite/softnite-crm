<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database: packages and one row per Admin (a customer company of Softnite CRM).
 * Each Admin's own data (agents, leads, calls …) lives in its own database "crm_t_{id}".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->decimal('price_per_agent', 10, 2)->default(0);   // ₹ per agent per month
            $table->unsignedInteger('max_agents')->default(5);
            $table->unsignedInteger('max_numbers')->default(1);       // virtual numbers
            $table->unsignedInteger('recording_days')->default(90);   // how long call recordings are kept
            $table->json('features')->nullable();                     // ["incoming","outgoing","facebook","quality"]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();                          // short code, e.g. "softnite"
            $table->string('company_name', 150);
            $table->string('contact_person', 120);
            $table->string('mobile', 15);
            $table->string('email', 150);
            $table->foreignId('package_id')->nullable()->constrained();
            $table->date('expiry_date')->nullable();
            $table->string('status', 12)->default('active');          // active | suspended
            $table->string('webhook_token', 40)->unique();            // secret part of the operator / Facebook webhook URLs
            $table->timestamps();
            $table->json('data')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('packages');
    }
};
