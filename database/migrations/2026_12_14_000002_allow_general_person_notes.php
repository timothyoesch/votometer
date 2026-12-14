<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * General notes about a member (D-058): a comment belongs to an affair, or –
 * only if its subject is a person – to no affair at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE comments ALTER COLUMN affair_id DROP NOT NULL');
        DB::statement("ALTER TABLE comments ADD CONSTRAINT comments_affair_or_person CHECK (affair_id IS NOT NULL OR commentable_type = 'person')");
    }

    public function down(): void
    {
        DB::statement('DELETE FROM comments WHERE affair_id IS NULL');
        DB::statement('ALTER TABLE comments DROP CONSTRAINT comments_affair_or_person');
        DB::statement('ALTER TABLE comments ALTER COLUMN affair_id SET NOT NULL');
    }
};
