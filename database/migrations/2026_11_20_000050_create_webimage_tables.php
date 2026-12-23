<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->uuid('guest_token')->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->json('settings')->nullable();
            $table->string('status', 16)->default('draft'); // draft | queued | processing | done | partial | failed
            $table->unsignedInteger('file_count')->default(0);
            $table->unsignedBigInteger('bytes_in')->default(0);
            $table->unsignedBigInteger('bytes_out')->default(0);
            $table->string('preset_name')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index('submitted_at');
        });

        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('source', 8)->default('upload'); // upload | tayon
            $table->string('tayon_media_uid', 64)->nullable();
            $table->string('original_name');
            $table->string('mime', 32);
            $table->unsignedBigInteger('bytes_in')->default(0);
            $table->unsignedInteger('width')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->string('path_original')->nullable();
            $table->json('overrides')->nullable();
            $table->char('settings_hash', 40)->nullable();
            $table->string('status', 16)->default('pending'); // importing | pending | queued | processing | done | failed
            $table->string('error')->nullable();
            $table->unsignedInteger('processed_ms')->nullable();
            $table->unsignedBigInteger('bytes_out')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['batch_id', 'position']);
            $table->index(['status', 'processed_at']);
        });

        Schema::create('outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('image_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_main')->default(true);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('bytes');
            $table->unsignedTinyInteger('quality')->nullable();
            $table->string('path')->nullable();
            $table->string('filename');
            $table->string('tayon_saved_uid', 64)->nullable();
            $table->timestamp('tayon_saved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('settings');
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('tayon_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->text('token');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->string('target_type', 32);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_actions');
        Schema::dropIfExists('tayon_connections');
        Schema::dropIfExists('presets');
        Schema::dropIfExists('outputs');
        Schema::dropIfExists('images');
        Schema::dropIfExists('batches');
    }
};
