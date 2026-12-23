<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks (D-108), small on purpose: no boards, projects, subtasks or
 * recurrence. Linked to a Geschäft, an Entscheid and/or a Ratsmitglied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('affair_id')->nullable()->constrained()->cascadeOnDelete();
            // An Entscheid of that Geschäft; a Kommissions-Entscheid makes the task Kommission content (D-103).
            $table->foreignUuid('vote_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['workspace_id', 'done_at', 'due_on']);
            $table->index(['assignee_id', 'done_at']);
            $table->index('person_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
