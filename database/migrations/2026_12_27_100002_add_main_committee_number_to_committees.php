<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subkommissionen know their main committee (`MainCommitteeNumber`, D-102).
 * Filled by the next members sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('committees', function (Blueprint $table) {
            $table->unsignedInteger('main_committee_number')->nullable()->after('is_subcommittee');
        });
    }

    public function down(): void
    {
        Schema::table('committees', function (Blueprint $table) {
            $table->dropColumn('main_committee_number');
        });
    }
};
