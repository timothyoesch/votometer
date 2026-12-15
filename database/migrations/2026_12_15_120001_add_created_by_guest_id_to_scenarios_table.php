<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guests with edit access create scenarios and manage their own (D-071).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scenarios', function (Blueprint $table) {
            // Instead of created_by; both null: the creator is unknown or deleted.
            $table->foreignUuid('created_by_guest_id')->nullable()->constrained('guests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('scenarios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_guest_id');
        });
    }
};
