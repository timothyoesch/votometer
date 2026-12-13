<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Global parliament data (PLAN.md §4.1): reference data, people and their
 * dated memberships. Keys from the OData service are stored as parl_* columns;
 * see docs/parliament-api.md §6 for the mapping.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cantons', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parl_number')->unique();
            $table->string('abbreviation', 2)->unique();
            $table->string('name_de');
            $table->string('name_fr')->nullable();
            $table->timestamps();
        });

        Schema::create('parl_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parl_number')->unique();
            $table->string('code');
            $table->string('abbreviation');
            $table->string('name_de');
            $table->string('name_fr')->nullable();
            $table->string('color_hex', 7)->nullable();
            $table->string('color_override', 7)->nullable();
            $table->boolean('active')->default(false);
            $table->timestamps();
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parl_number')->unique();
            $table->string('abbreviation')->nullable();
            $table->string('name_de');
            $table->string('name_fr')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
        });

        Schema::create('committees', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parl_number')->unique();
            $table->string('abbreviation')->nullable();
            $table->string('name_de');
            $table->string('name_fr')->nullable();
            $table->string('council', 2)->nullable();
            $table->string('type')->nullable();
            $table->timestamps();
        });

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('person_number')->unique();
            $table->unsignedInteger('person_id_code')->nullable()->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('official_name')->nullable();
            $table->string('gender', 1)->nullable();
            $table->date('birth_date')->nullable();
            $table->date('death_date')->nullable();
            $table->string('language', 2)->nullable();
            $table->string('portrait_path')->nullable();
            $table->timestamp('portrait_synced_at')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
        });

        Schema::create('council_memberships', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('council', 2);
            $table->foreignId('canton_id')->nullable()->constrained()->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('seat_number')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestamps();

            $table->index(['council', 'start_date', 'end_date']);
        });

        Schema::create('council_presidencies', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('council', 2);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->index(['council', 'start_date', 'end_date']);
        });

        Schema::create('parl_group_memberships', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parl_group_id')->constrained()->cascadeOnDelete();
            $table->string('function')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->index(['person_id', 'start_date', 'end_date']);
        });

        Schema::create('party_memberships', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->index(['person_id', 'start_date', 'end_date']);
        });

        Schema::create('committee_memberships', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('committee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('function_code')->nullable();
            $table->string('function')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->index(['committee_id', 'start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        foreach (['committee_memberships', 'party_memberships', 'parl_group_memberships', 'council_presidencies',
            'council_memberships', 'people', 'committees', 'parties', 'parl_groups', 'cantons'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
