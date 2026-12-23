<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comments remember the Entscheid they were written in (D-103): on the
 * Entscheid, on one of its scenarios, or about a member from its member
 * dialog. Kommission content inherits the visibility of its Entscheid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->foreignUuid('context_vote_id')->nullable()->after('commentable_id')->constrained('votes')->cascadeOnDelete();
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->index('committee_id');
        });

        DB::table('comments')->where('commentable_type', 'vote')->update(['context_vote_id' => DB::raw('commentable_id::uuid')]);
        DB::statement(<<<'SQL'
            UPDATE comments SET context_vote_id = scenarios.vote_id
            FROM scenarios
            WHERE comments.commentable_type = 'scenario' AND scenarios.id = comments.commentable_id::uuid
            SQL);
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->dropIndex(['committee_id']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('context_vote_id');
        });
    }
};
