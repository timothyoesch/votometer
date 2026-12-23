<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A second token per invitation, for the link people copy when the e-mail
 * doesn't arrive (D-092). Stored as a SHA-256 hash, like the e-mailed one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_invitations', function (Blueprint $table) {
            $table->string('copy_token_hash', 64)->nullable()->unique()->after('token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_invitations', function (Blueprint $table) {
            $table->dropColumn('copy_token_hash');
        });
    }
};
