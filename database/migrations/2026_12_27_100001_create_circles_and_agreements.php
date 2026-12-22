<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kreise for Kommissionsarbeit and accepted agreements (D-102).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->boolean('committee_work')->default(false)->after('slug');
        });

        Schema::create('circles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('circle_user', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('circle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['circle_id', 'user_id']);
        });

        Schema::create('circle_committee', function (Blueprint $table) {
            $table->foreignUuid('circle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('committee_id')->constrained()->cascadeOnDelete();

            $table->primary(['circle_id', 'committee_id']);
        });

        Schema::create('agreement_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('agreement', 40);
            $table->unsignedInteger('version');
            $table->timestamp('accepted_at');

            $table->unique(['user_id', 'agreement', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_acceptances');
        Schema::dropIfExists('circle_committee');
        Schema::dropIfExists('circle_user');
        Schema::dropIfExists('circles');

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('committee_work');
        });
    }
};
