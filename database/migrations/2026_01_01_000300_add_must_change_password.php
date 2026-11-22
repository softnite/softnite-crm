<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central database: a Master Admin made by "crm:create-master" must choose an own password at the first login. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'users',
            fn (Blueprint $table) => $table->boolean('must_change_password')->default(false)->after('password'),
        );
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('must_change_password'));
    }
};
