<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications (D-107): the in-app bell (Laravel's database notifications),
 * preferences per user and workspace, and Geschäfte someone follows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            // E-mail right away; the bell always gets them.
            $table->boolean('mentions')->default(true);
            $table->boolean('replies')->default(true);
            // The daily digest (opt-in).
            $table->boolean('digest_changes')->default(false);
            $table->boolean('digest_people')->default(false);
            $table->boolean('digest_followed')->default(false);
            $table->timestamp('digest_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'workspace_id']);
        });

        Schema::create('affair_followers', function (Blueprint $table) {
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['affair_id', 'user_id']);
            $table->index(['user_id', 'workspace_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affair_followers');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
    }
};
