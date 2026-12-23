<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trash, workspace export and deletion (D-111).
 */
return new class extends Migration
{
    /** What the trash holds; deleted rows show who deleted them. */
    private const array TRASHED = ['affairs', 'votes', 'scenarios', 'results'];

    public function up(): void
    {
        foreach (self::TRASHED as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('deleted_by')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            });
        }

        // Deleting a workspace locks it for seven days first.
        Schema::table('workspaces', function (Blueprint $table) {
            $table->timestamp('deletion_requested_at')->nullable();
            $table->foreignId('deletion_requested_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('workspace_exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            // pending, ready, failed
            $table->string('status', 16)->default('pending');
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_exports');

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deletion_requested_by');
            $table->dropColumn('deletion_requested_at');
        });

        foreach (self::TRASHED as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropConstrainedForeignId('deleted_by');
            });
        }
    }
};
