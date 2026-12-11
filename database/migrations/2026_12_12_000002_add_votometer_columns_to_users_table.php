<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('organisation_id')->nullable()->after('email')->constrained()->nullOnDelete();
            $table->boolean('is_super_admin')->default(false)->after('organisation_id');
            $table->timestamp('deactivated_at')->nullable()->after('is_super_admin');
            // Remembered workspace for /dashboard; no foreign key because workspaces are created later.
            $table->uuid('current_workspace_id')->nullable()->after('deactivated_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organisation_id');
            $table->dropColumn(['is_super_admin', 'deactivated_at', 'current_workspace_id']);
        });
    }
};
