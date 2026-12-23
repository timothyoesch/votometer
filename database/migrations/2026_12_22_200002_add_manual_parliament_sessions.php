<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sessions entered by super admins (D-096): OData lists a session only once
 * it has begun, and extraordinary sessions are called at short notice. The
 * dates published on parlament.ch move here from the config, so there is one
 * place to look.
 */
return new class extends Migration
{
    /** From parlament.ch, «Sessionsdaten» (checked 22.12.2026). */
    private const PUBLISHED = [
        ['Frühjahrssession 2027', '2027-03-01', '2027-03-19'],
        ['Sondersession 2027', '2027-04-19', '2027-04-23'],
        ['Sommersession 2027', '2027-05-31', '2027-06-18'],
        ['Herbstsession 2027', '2027-09-13', '2027-10-01'],
        ['Wintersession 2027', '2027-12-06', '2027-12-23'],
        ['Frühjahrssession 2028', '2028-02-28', '2028-03-17'],
        ['Sondersession 2028', '2028-05-01', '2028-05-05'],
        ['Sommersession 2028', '2028-05-29', '2028-06-18'],
        ['Herbstsession 2028', '2028-09-11', '2028-09-29'],
        ['Wintersession 2028', '2028-11-27', '2028-12-15'],
    ];

    public function up(): void
    {
        Schema::table('parliament_sessions', function (Blueprint $table) {
            // Null for sessions entered by hand.
            $table->unsignedInteger('parl_id')->nullable()->change();
            $table->string('source', 10)->default('odata')->after('parl_id');
            $table->index(['start_date', 'end_date']);
        });

        $now = now();
        DB::table('parliament_sessions')->insert(array_map(fn (array $session) => [
            'parl_id' => null,
            'source' => 'manual',
            'name' => $session[0],
            'start_date' => $session[1],
            'end_date' => $session[2],
            'created_at' => $now,
            'updated_at' => $now,
        ], self::PUBLISHED));
    }

    public function down(): void
    {
        DB::table('parliament_sessions')->where('source', 'manual')->delete();

        Schema::table('parliament_sessions', function (Blueprint $table) {
            $table->dropIndex(['start_date', 'end_date']);
            $table->dropColumn('source');
            $table->unsignedInteger('parl_id')->nullable(false)->change();
        });
    }
};
