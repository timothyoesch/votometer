<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A contact log with a Haltung belongs to the Entscheid its Haltung went to
 * (D-104), so it shows only there among the Entscheide of the Geschäft.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('comments')
            ->whereNull('context_vote_id')
            ->whereNotNull('resulting_vote_id')
            ->update(['context_vote_id' => DB::raw('resulting_vote_id')]);
    }

    public function down(): void
    {
        // The context of these comments can't be told apart afterwards; it stays.
    }
};
