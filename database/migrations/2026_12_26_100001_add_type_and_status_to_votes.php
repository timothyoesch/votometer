<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entscheid types and status (D-088, D-101). Existing votes are Abstimmungen:
 * «entschieden» with a linked result, «geplant» otherwise. `committee_id`
 * prepares Kommissions-Entscheide (Phase 9); the UI does not use it yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->string('type', 20)->default('abstimmung')->after('council');
            $table->string('status', 20)->default('geplant')->after('type');
            $table->foreignId('committee_id')->nullable()->after('council')->constrained('committees')->restrictOnDelete();
            // Antrag: who submitted it, when, and its text (rich text, D-055).
            $table->foreignId('author_person_id')->nullable()->after('status')->constrained('people')->nullOnDelete();
            $table->date('submitted_on')->nullable()->after('author_person_id');
            $table->json('text_json')->nullable()->after('description');
            $table->text('text_html')->nullable()->after('text_json');

            $table->index(['affair_id', 'status']);
        });

        DB::table('votes')->whereNotNull('result_id')->update(['status' => 'entschieden']);
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->dropIndex(['affair_id', 'status']);
            $table->dropConstrainedForeignId('committee_id');
            $table->dropConstrainedForeignId('author_person_id');
            $table->dropColumn(['type', 'status', 'submitted_on', 'text_json', 'text_html']);
        });
    }
};
