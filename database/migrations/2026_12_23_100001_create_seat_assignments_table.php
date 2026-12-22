<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seat history (D-097). OData only knows today's seats, so the nightly sync
 * records a change when it sees one. History starts with this release: the
 * seats of today's members are taken back to the start of their mandate.
 *
 * Main committees (D-097): `MainCommitteeNumber` is set on subcommittees
 * only, and `Abbreviation1` («WAK-N») is filled where `Abbreviation` is not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('council', 2);
            $table->unsignedSmallInteger('seat_number');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            // Start taken from the mandate, not seen by the sync.
            $table->boolean('backfilled')->default(false);
            $table->timestamps();

            $table->index(['council', 'start_date', 'end_date']);
            $table->index(['person_id', 'council']);
        });

        $now = now();
        $rows = DB::table('council_memberships')
            ->whereNotNull('seat_number')
            ->get(['person_id', 'council', 'seat_number', 'start_date'])
            ->map(fn (object $m) => [
                'person_id' => $m->person_id,
                'council' => $m->council,
                'seat_number' => $m->seat_number,
                'start_date' => $m->start_date,
                'end_date' => null,
                'backfilled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('seat_assignments')->insert($chunk);
        }

        Schema::table('committees', function (Blueprint $table) {
            $table->boolean('is_subcommittee')->default(false)->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('committees', fn (Blueprint $table) => $table->dropColumn('is_subcommittee'));
        Schema::dropIfExists('seat_assignments');
    }
};
