<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interessenbindungen (D-100): the parliament's register (OData
 * `PersonInterest`, today's ties only) and Lobbywatch.ch's own list with its
 * classification, plus the access-badge holders Lobbywatch records.
 * `people.lobbywatch_id` maps a member to Lobbywatch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_interests', function (Blueprint $table) {
            $table->id();
            $table->uuid('parl_id')->unique();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('organisation', 500);
            $table->string('legal_form')->nullable();
            $table->string('body')->nullable();
            $table->string('function')->nullable();
            $table->boolean('paid')->default(false);
            $table->date('date_from')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            // `Agency` in OData, «F» or «T»; meaning not documented (D-100).
            $table->string('agency', 4)->nullable();
            $table->timestamps();

            $table->index(['person_id', 'sort_order']);
        });

        Schema::table('people', function (Blueprint $table) {
            $table->unsignedInteger('lobbywatch_id')->nullable()->unique()->after('person_id_code');
        });

        Schema::create('lobbywatch_interests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lobbywatch_id')->unique();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('organisation', 500);
            $table->string('legal_form')->nullable();
            // `art` and `funktion_im_gremium`: Lobbywatch codes («vorstand», «praesident»).
            $table->string('kind', 40)->nullable();
            $table->string('function', 40)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('lobby_group')->nullable();
            $table->string('branch')->nullable();
            // tief | mittel | hoch
            $table->string('effectiveness', 10)->nullable();
            // CHF per year: 0 unpaid, 1 paid (amount unknown), null unknown.
            $table->unsignedInteger('compensation')->nullable();
            $table->date('date_from')->nullable();
            $table->timestamps();

            $table->index('person_id');
        });

        // Everyone Lobbywatch records as holding one of the member's badges,
        // former holders included: the API does not tell them apart (D-100).
        Schema::create('lobbywatch_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->unsignedBigInteger('lobbywatch_person_id');
            $table->string('name');
            $table->string('function')->nullable();
            // Current mandates: [{organisation, kind, function, branch}].
            $table->json('mandates');
            $table->timestamps();

            $table->unique(['person_id', 'lobbywatch_person_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lobbywatch_guests');
        Schema::dropIfExists('lobbywatch_interests');
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn('lobbywatch_id'));
        Schema::dropIfExists('person_interests');
    }
};
