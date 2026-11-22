<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database: ways to reach a person whose app is closed.
 *   push_subscriptions   phones and browsers that asked for notifications
 *   whatsapp_messages    notifications sent from the Admin's own WhatsApp number
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique(); // one phone belongs to the person logged in on it
            $table->string('public_key', 190);
            $table->string('auth_token', 190);
            $table->timestamps();
        });
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->string('kind', 30);
            $table->string('text', 500);
            $table->string('status', 10); // sent | failed
            $table->string('meta_id', 120)->nullable();
            $table->string('error', 250)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('push_subscriptions');
    }
};
