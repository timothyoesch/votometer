<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comments and contact logs (PLAN.md §4.2, §7.2). Every comment belongs to an
 * affair (roll-up rule) and to one subject: the affair, a vote, a scenario
 * or a person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            // affair | vote | scenario | person (morph map); string IDs fit UUIDs and person IDs.
            $table->string('commentable_type');
            $table->string('commentable_id');
            $table->uuid('parent_id')->nullable();
            $table->string('kind');
            // Tiptap JSON as written; HTML rendered by the server from it (D-055).
            $table->jsonb('body_json');
            $table->text('body_html');
            $table->text('body_text');
            $table->actor('author', nullable: false);
            $table->date('contact_date')->nullable();
            $table->string('contact_channel')->nullable();
            $table->string('resulting_stance')->nullable();
            $table->foreignUuid('resulting_vote_id')->nullable()->constrained('votes')->nullOnDelete();
            $table->uuid('resulting_batch_id')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['affair_id', 'created_at']);
            $table->index(['commentable_type', 'commentable_id']);
            $table->index('parent_id');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('comments')->cascadeOnDelete();
        });

        Schema::create('comment_mentions', function (Blueprint $table) {
            $table->foreignUuid('comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->primary(['comment_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_mentions');
        Schema::dropIfExists('comments');
    }
};
