<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database: a call recording in another language.
 *   call_transcripts   what was said, once per call (made from the recording)
 *   call_voices        the same in one language: text and spoken audio, kept so it is paid for only once
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_transcripts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 12); // working | done | failed
            $table->string('job_id', 80)->nullable();
            $table->string('language', 5)->nullable();
            $table->json('lines')->nullable(); // [{who, text}]
            $table->string('error', 250)->nullable();
            $table->timestamps();
        });
        Schema::create('call_voices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->constrained()->cascadeOnDelete();
            $table->string('language', 5);
            $table->string('status', 12); // working | done | failed
            $table->json('lines')->nullable();
            $table->string('audio_path', 190)->nullable();
            $table->string('error', 250)->nullable();
            $table->timestamps();
            $table->unique(['call_log_id', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_voices');
        Schema::dropIfExists('call_transcripts');
    }
};
