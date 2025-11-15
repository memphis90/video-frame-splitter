<?php
// database/migrations/2024_01_01_000001_create_videos_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->string('guest_id')->nullable()->index();
            $table->string('original_filename');
            $table->string('stored_path');
            $table->enum('status', ['queued', 'processing', 'completed', 'failed'])->default('queued');
            $table->enum('mode', ['fps', 'interval']);
            $table->decimal('fps', 5, 2)->nullable();
            $table->decimal('interval_seconds', 5, 2)->nullable();
            $table->enum('format', ['png', 'jpg'])->default('jpg');
            $table->integer('resize_width')->nullable();
            $table->integer('resize_height')->nullable();
            $table->integer('duration')->nullable()->comment('Duration in seconds');
            $table->bigInteger('filesize')->nullable()->comment('File size in bytes');
            $table->string('zip_path')->nullable();
            $table->text('error_message')->nullable();
            $table->integer('frames_count')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videos');
    }
};
