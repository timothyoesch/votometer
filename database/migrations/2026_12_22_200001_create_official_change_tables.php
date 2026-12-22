<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 of v1.0.0: shared parliament data reused for a while, decisions
 * (Beschlüsse) per bill, sessions, and a change log of the official data.
 * All global: they hold public data only (D-094).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('official_votes', function (Blueprint $table) {
            $table->timestamp('synced_at')->nullable();
        });
        DB::table('official_votes')->update(['synced_at' => DB::raw('updated_at')]);

        // OData `Resolution`: one decision of a council or committee on a bill.
        Schema::create('official_resolutions', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('official_affair_id')->constrained()->cascadeOnDelete();
            // Null for bill 0 (the affair itself) and bills we don't keep.
            $table->foreignId('official_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->date('resolution_date');
            $table->string('council', 2)->nullable();
            $table->string('committee')->nullable();
            $table->text('text')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestamps();
            $table->index(['official_affair_id', 'resolution_date']);
        });

        Schema::create('official_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('official_affair_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            // The vote or resolution, for the kinds that have one.
            $table->nullableMorphs('subject');
            $table->jsonb('old')->nullable();
            $table->jsonb('new')->nullable();
            // The date the source names, if any (status date, vote, decision).
            $table->date('occurred_on')->nullable();
            $table->timestamp('detected_at');
            $table->index(['official_affair_id', 'detected_at']);
            $table->index(['kind', 'detected_at']);
        });

        Schema::create('parliament_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parl_id')->unique();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parliament_sessions');
        Schema::dropIfExists('official_changes');
        Schema::dropIfExists('official_resolutions');

        Schema::table('official_votes', function (Blueprint $table) {
            $table->dropColumn('synced_at');
        });
    }
};
