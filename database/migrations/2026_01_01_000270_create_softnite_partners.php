<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database — Softnite's own partners (people / firms who bring Admins to Softnite, e.g. resellers).
 * The Master Admin adds a partner once (Master → Partners) and picks it on each Admin (tenants.softnite_partner_id).
 * Not the same as an Admin's own "partners" (its client companies, in the Admin's database).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('softnite_partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('contact_person', 120)->nullable();
            $table->string('mobile', 15)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedBigInteger('softnite_partner_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('softnite_partner_id');
        });
        Schema::dropIfExists('softnite_partners');
    }
};
