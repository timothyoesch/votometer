<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Official results as an entity of their own in an affair (D-082). Until
 * v0.1.2, a vote pointed straight at the official vote; every such link
 * becomes a result that the vote points at.
 *
 * Plain SQL, no models or enums: later changes to them must not change what
 * this migration does. PostgreSQL runs it in one transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('affair_id')->constrained()->cascadeOnDelete();
            $table->foreignId('official_vote_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('majority_rule');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('CREATE UNIQUE INDEX results_affair_official_vote_unique ON results (affair_id, official_vote_id) WHERE deleted_at IS NULL');

        Schema::table('votes', function (Blueprint $table) {
            $table->foreignUuid('result_id')->nullable()->constrained()->nullOnDelete();
        });

        // One result per affair and official vote. Votes still in use decide on
        // title, majority rule and deleted_at, before deleted ones: a result
        // that only deleted votes used must not turn up in the affair.
        DB::statement(<<<'SQL'
            INSERT INTO results (id, workspace_id, affair_id, official_vote_id, title, majority_rule, created_at, updated_at, deleted_at)
            SELECT DISTINCT ON (v.affair_id, v.official_vote_id)
                gen_random_uuid(), v.workspace_id, v.affair_id, v.official_vote_id,
                left(coalesce(nullif(trim(o.subject), ''), nullif(trim(o.meaning_yes), ''), v.title), 255),
                v.majority_rule, o.created_at, o.updated_at, v.deleted_at
            FROM votes v
            JOIN official_votes o ON o.id = v.official_vote_id
            ORDER BY v.affair_id, v.official_vote_id, (v.deleted_at IS NOT NULL), v.created_at, v.id
            SQL);

        DB::statement(<<<'SQL'
            UPDATE votes v SET result_id = r.id
            FROM results r
            WHERE r.affair_id = v.affair_id AND r.official_vote_id = v.official_vote_id
            SQL);

        $lost = DB::table('votes')->whereNotNull('official_vote_id')->whereNull('result_id')->count();

        if ($lost > 0) {
            throw new RuntimeException("{$lost} votes would lose their official result. Nothing was changed.");
        }

        Schema::table('votes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('official_vote_id');
        });
    }

    /**
     * Results that no vote uses, and titles given to results, are lost.
     */
    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->foreignId('official_vote_id')->nullable()->constrained()->nullOnDelete();
        });

        DB::statement('UPDATE votes v SET official_vote_id = r.official_vote_id FROM results r WHERE r.id = v.result_id');

        Schema::table('votes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('result_id');
        });

        Schema::dropIfExists('results');
    }
};
