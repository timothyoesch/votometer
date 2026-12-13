<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Workspace data for affairs and votes (PLAN.md §4.2). Every table carries
 * workspace_id, so BelongsToWorkspace scopes it directly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('official_affair_relations', function (Blueprint $table) {
            // Shown before the related affair is imported (or if it never is).
            $table->text('related_title')->nullable()->after('related_short_number');
            $table->string('related_type_abbreviation')->nullable()->after('relation_type');
        });

        Schema::create('labels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('color', 7);
            $table->timestamps();

            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('affairs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('official_affair_id')->nullable()->constrained()->nullOnDelete();
            $table->string('short_number')->nullable();
            $table->text('title');
            $table->foreignId('business_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->nullable();
            $table->date('status_date')->nullable();
            $table->date('submission_date')->nullable();
            $table->text('summary')->nullable();
            $table->jsonb('extra')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['workspace_id', 'deleted_at']);
        });

        // An official affair can be tracked once per workspace.
        DB::statement('CREATE UNIQUE INDEX affairs_workspace_official_unique ON affairs (workspace_id, official_affair_id) WHERE official_affair_id IS NOT NULL AND deleted_at IS NULL');

        Schema::create('affair_label', function (Blueprint $table) {
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('label_id')->constrained()->cascadeOnDelete();
            $table->primary(['affair_id', 'label_id']);
        });

        // Official topics of the affair: copied from the official affair on
        // import (and re-sync), chosen by hand for manual affairs.
        Schema::create('affair_topic', function (Blueprint $table) {
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->primary(['affair_id', 'topic_id']);
        });

        Schema::create('affair_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('title');
            // Either a link or an uploaded file (media library, private disk).
            $table->text('url')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // "Gotte/Götti": who talks to which member about this affair (UI in Phase 8).
        Schema::create('affair_member_owners', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['affair_id', 'person_id', 'user_id']);
        });

        Schema::create('votes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            $table->string('council', 2);
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('official_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->date('planned_date')->nullable();
            $table->date('roster_date');
            $table->string('our_position');
            $table->string('majority_rule');
            $table->foreignId('official_vote_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['affair_id', 'position']);
        });
    }

    public function down(): void
    {
        foreach (['votes', 'affair_member_owners', 'affair_documents', 'affair_topic', 'affair_label', 'affairs', 'labels'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('official_affair_relations', function (Blueprint $table) {
            $table->dropColumn(['related_title', 'related_type_abbreviation']);
        });
    }
};
