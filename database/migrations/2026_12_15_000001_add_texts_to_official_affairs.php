<?php

use App\Parliament\ODataClient;
use App\Parliament\ParliamentHtml;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Texts of an affair (submitted text, reasons, Federal Council answer and
 * proposal, initial situation), sanitised (D-061). Already imported affairs
 * are backfilled from the stored raw record, so no resync is needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('official_affairs', function (Blueprint $table) {
            $table->text('submitted_text')->nullable();
            $table->text('reason_text')->nullable();
            $table->text('federal_council_response_text')->nullable();
            $table->text('federal_council_proposal_text')->nullable();
            $table->date('federal_council_proposal_date')->nullable();
            $table->text('initial_situation')->nullable();
        });

        DB::table('official_affairs')->whereNotNull('raw')->orderBy('id')->each(function (object $row) {
            /** @var array<string, mixed> $raw */
            $raw = json_decode((string) $row->raw, true) ?: [];

            DB::table('official_affairs')->where('id', $row->id)->update([
                ...ParliamentHtml::texts($raw),
                'federal_council_proposal_date' => ODataClient::date($raw['FederalCouncilProposalDate'] ?? null)?->toDateString(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('official_affairs', function (Blueprint $table) {
            $table->dropColumn([
                'submitted_text', 'reason_text', 'federal_council_response_text',
                'federal_council_proposal_text', 'federal_council_proposal_date', 'initial_situation',
            ]);
        });
    }
};
