<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official affairs, bills and votes (PLAN.md §4.1). Topics and business types
 * are synced in Phase 2; affairs are imported in Phase 3, votes in Phase 6.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parl_tag_id')->unique();
            $table->string('name_de');
            $table->string('name_fr')->nullable();
            $table->timestamps();
        });

        Schema::create('business_types', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parl_id')->unique();
            $table->string('name_de');
            $table->string('name_fr')->nullable();
            $table->string('abbreviation_de')->nullable();
            $table->string('abbreviation_fr')->nullable();
            $table->timestamps();
        });

        Schema::create('official_affairs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parl_business_id')->unique();
            $table->string('short_number')->unique();
            $table->text('title_de');
            $table->text('title_fr')->nullable();
            $table->foreignId('business_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category')->nullable();
            $table->string('status')->nullable();
            $table->date('status_date')->nullable();
            $table->date('submission_date')->nullable();
            $table->string('submitted_by')->nullable();
            $table->string('submission_council', 2)->nullable();
            $table->string('first_council', 2)->nullable();
            $table->string('responsible_department')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('official_affair_topic', function (Blueprint $table) {
            $table->foreignId('official_affair_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->primary(['official_affair_id', 'topic_id']);
        });

        Schema::create('official_affair_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('official_affair_id')->constrained()->cascadeOnDelete();
            // The related affair may not be imported (yet).
            $table->string('related_short_number');
            $table->foreignId('related_official_affair_id')->nullable()->constrained('official_affairs')->nullOnDelete();
            $table->string('relation_type')->nullable();
            $table->timestamps();

            $table->unique(['official_affair_id', 'related_short_number']);
        });

        Schema::create('official_bills', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('official_affair_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('bill_number');
            $table->string('number')->unique();
            $table->text('title_de')->nullable();
            $table->text('title_fr')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestamps();
        });

        Schema::create('rapporteurs', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('official_affair_id')->constrained()->cascadeOnDelete();
            $table->foreignId('official_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('person_number');
            $table->string('council', 2)->nullable();
            $table->foreignId('committee_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('official_votes', function (Blueprint $table) {
            $table->id();
            $table->string('council', 2);
            // NR votes come from OData, SR votes from OpenParlData (D-014).
            $table->string('source');
            $table->string('source_id');
            $table->timestamp('voted_at')->nullable();
            $table->foreignId('official_affair_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('official_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->string('registration_number')->nullable();
            $table->text('subject')->nullable();
            $table->text('meaning_yes')->nullable();
            $table->text('meaning_no')->nullable();
            $table->unsignedSmallInteger('yes_count')->nullable();
            $table->unsignedSmallInteger('no_count')->nullable();
            $table->unsignedSmallInteger('abstain_count')->nullable();
            $table->unsignedSmallInteger('absent_count')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestamps();

            $table->unique(['source', 'source_id']);
        });

        Schema::create('official_votings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('official_vote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('decision');
            $table->timestamps();

            $table->unique(['official_vote_id', 'person_id']);
        });
    }

    public function down(): void
    {
        foreach (['official_votings', 'official_votes', 'rapporteurs', 'official_bills', 'official_affair_relations',
            'official_affair_topic', 'official_affairs', 'business_types', 'topics'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
