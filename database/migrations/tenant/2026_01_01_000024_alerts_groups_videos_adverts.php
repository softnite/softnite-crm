<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database:
 *   alerts               notifications for an agent or a partner login
 *   chat_groups …        group chats a partner makes with its agents
 *   training_videos …    videos a partner shares with chosen agents (deleted after 90 days)
 *   app_adverts          banner or small video on the agent app's home screen
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('text', 255); // English text, translated when shown
            $table->json('params')->nullable();
            $table->string('url', 190)->nullable();
            $table->string('ref', 100)->nullable(); // the same ref is sent to a person only once
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'ref']);
            $table->index(['user_id', 'read_at']);
        });

        Schema::create('chat_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();
        });
        Schema::create('chat_group_user', function (Blueprint $table) {
            $table->foreignId('chat_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->primary(['chat_group_id', 'user_id']);
        });
        Schema::create('chat_group_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('training_videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('path', 190);
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });
        Schema::create('training_video_user', function (Blueprint $table) {
            $table->foreignId('training_video_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['training_video_id', 'user_id']);
        });

        Schema::create('app_adverts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('kind', 10); // image | video
            $table->string('path', 190);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tables = [
            'app_adverts',
            'training_video_user',
            'training_videos',
            'chat_group_messages',
            'chat_group_user',
            'chat_groups',
            'alerts',
        ];
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
