<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `affairs.summary` became the Briefing, a text document (D-098); its text
 * was moved there by 2026_12_24_100001_add_text_documents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affairs', function (Blueprint $table) {
            $table->dropColumn('summary');
        });
    }

    public function down(): void
    {
        Schema::table('affairs', function (Blueprint $table) {
            $table->text('summary')->nullable()->after('submission_date');
        });
    }
};
