<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kommissions-Entscheide (D-106): who substitutes whom, who presides, and
 * the official totals. Never individual votes from the sitting (D-090).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vote_substitutions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vote_id')->constrained()->cascadeOnDelete();
            // «X wird vertreten durch Y»
            $table->foreignId('person_id')->constrained('people');
            $table->foreignId('substitute_person_id')->constrained('people');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['vote_id', 'person_id']);
            $table->unique(['vote_id', 'substitute_person_id']);
        });

        Schema::table('votes', function (Blueprint $table) {
            // Who presides, if not the chair from the memberships.
            $table->foreignId('presiding_person_id')->nullable()->after('committee_id')->constrained('people');
            $table->unsignedSmallInteger('committee_yes')->nullable()->after('result_id');
            $table->unsignedSmallInteger('committee_no')->nullable()->after('committee_yes');
            $table->unsignedSmallInteger('committee_abstain')->nullable()->after('committee_no');
            $table->string('committee_outcome', 16)->nullable()->after('committee_abstain');
        });
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presiding_person_id');
            $table->dropColumn(['committee_yes', 'committee_no', 'committee_abstain', 'committee_outcome']);
        });

        Schema::dropIfExists('vote_substitutions');
    }
};
