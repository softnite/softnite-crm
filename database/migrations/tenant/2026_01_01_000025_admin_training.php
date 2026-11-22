<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database: training the Admin gives to chosen agents.
 *   trainings        title and note
 *   training_files   its PDF, audio and video files, each in one language
 *   training_user    the agents who see it
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });
        Schema::create('training_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $table->string('language', 5);
            $table->string('kind', 10); // pdf | audio | video
            $table->string('name', 190);
            $table->string('path', 190);
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });
        Schema::create('training_user', function (Blueprint $table) {
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['training_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_user');
        Schema::dropIfExists('training_files');
        Schema::dropIfExists('trainings');
    }
};
