<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Verified by X on …» for a scenario (PLAN.md §6.4). state_hash is the
 * fingerprint of all assessments at that moment; a later change makes the
 * verification outdated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scenario_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('scenario_id')->constrained()->cascadeOnDelete();
            $table->actor('verified_by', nullable: false);
            $table->text('comment')->nullable();
            $table->string('state_hash', 64);
            $table->timestamp('verified_at');
            $table->timestamps();

            $table->index(['scenario_id', 'verified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scenario_verifications');
    }
};
