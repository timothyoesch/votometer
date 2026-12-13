<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scenarios, assessments and their append-only history (PLAN.md §3.3–3.5, §4.2, D-021).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scenarios', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vote_id')->constrained()->cascadeOnDelete();
            $table->uuid('parent_scenario_id')->nullable();
            $table->string('name');
            $table->boolean('is_main')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Phase 7 (locking) uses these; read-only checks already respect them.
            $table->actor('locked_by');
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Self-reference after the table (and its primary key) exists.
        Schema::table('scenarios', function (Blueprint $table) {
            $table->foreign('parent_scenario_id')->references('id')->on('scenarios')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX scenarios_one_main_per_vote ON scenarios (vote_id) WHERE is_main AND deleted_at IS NULL');

        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('scenario_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('stance')->default('unknown');
            $table->string('confidence')->nullable();
            $table->string('source')->nullable();
            $table->text('note')->nullable();
            // Not on the vote's roster any more (e.g. after a replacement): kept, but not counted.
            $table->boolean('off_roster')->default(false);
            $table->actor('updated_by');
            $table->timestamps();

            $table->unique(['scenario_id', 'person_id']);
        });

        Schema::create('assessment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('scenario_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->uuid('batch_id')->index();
            // Set on the events of an undo: the batch that was undone.
            $table->uuid('undo_of_batch_id')->nullable()->index();
            $table->actor('actor');
            $table->string('old_stance');
            $table->string('new_stance');
            $table->string('old_confidence')->nullable();
            $table->string('new_confidence')->nullable();
            $table->string('old_source')->nullable();
            $table->string('new_source')->nullable();
            $table->text('old_note')->nullable();
            $table->text('new_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['scenario_id', 'created_at']);
            $table->index(['person_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_events');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('scenarios');
    }
};
