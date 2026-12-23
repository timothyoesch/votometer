<?php

namespace App\Workspaces;

use App\Models\AffairDocument;
use App\Models\Workspace;
use App\Support\RichText\TiptapMarkdown;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * A workspace as a ZIP (D-111): JSON and CSV per table, the uploaded files,
 * text documents as Markdown and JSON. Without Kommission content (D-103)
 * and without what is in the trash. Reads the tables directly: it runs in
 * the queue, where the visibility scopes don't apply, so every filter here
 * is explicit.
 */
class WorkspaceExporter
{
    /** Columns that are internal or repeated elsewhere. */
    private const array SKIP = ['body_json', 'raw', 'token_hash', 'session_token_hash', 'password'];

    public function write(Workspace $workspace, string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write {$path}.");
        }

        $ids = $this->ids($workspace);
        $tables = $this->tables($workspace, $ids);

        foreach ($tables as $name => $rows) {
            $zip->addFromString("{$name}.json", (string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $zip->addFromString("{$name}.csv", self::csv($rows));
        }

        $this->documents($zip, $ids['affairs']);
        $zip->addFromString('LIESMICH.txt', __('exports.readme', ['workspace' => $workspace->name, 'date' => now()->format('d.m.Y H:i')]));
        $zip->close();
    }

    /**
     * What may go into the export: live Geschäfte, their Entscheide outside
     * every Kommission, and the scenarios of those.
     *
     * @return array{affairs: list<string>, votes: list<string>, committeeVotes: list<string>, scenarios: list<string>}
     */
    private function ids(Workspace $workspace): array
    {
        $affairs = DB::table('affairs')->where('workspace_id', $workspace->id)->whereNull('deleted_at')->pluck('id')->all();
        $votes = DB::table('votes')->whereIn('affair_id', $affairs)->whereNull('deleted_at')->whereNull('committee_id')->pluck('id')->all();
        $committeeVotes = DB::table('votes')->where('workspace_id', $workspace->id)->whereNotNull('committee_id')->pluck('id')->all();
        $scenarios = DB::table('scenarios')->whereIn('vote_id', $votes)->whereNull('deleted_at')->pluck('id')->all();

        $strings = fn (array $ids): array => array_values(array_map('strval', $ids));

        return ['affairs' => $strings($affairs), 'votes' => $strings($votes), 'committeeVotes' => $strings($committeeVotes), 'scenarios' => $strings($scenarios)];
    }

    /**
     * @param  array{affairs: list<string>, votes: list<string>, committeeVotes: list<string>, scenarios: list<string>}  $ids
     * @return array<string, list<array<string, mixed>>>
     */
    private function tables(Workspace $workspace, array $ids): array
    {
        $ws = $workspace->id;
        $rows = fn ($query) => array_values(array_map(fn ($row) => array_diff_key((array) $row, array_flip(self::SKIP)), $query->get()->all()));

        $tables = [
            'arbeitsbereich' => [[
                'id' => $workspace->id, 'name' => $workspace->name, 'slug' => $workspace->slug,
                'committee_work' => $workspace->committee_work, 'created_at' => $workspace->created_at?->toIso8601String(),
            ]],
            'mitglieder' => $rows(DB::table('workspace_user')->join('users', 'users.id', '=', 'workspace_user.user_id')
                ->where('workspace_user.workspace_id', $ws)
                ->select('users.id', 'users.name', 'users.email', 'workspace_user.role', 'workspace_user.joined_at')),
            'labels' => $rows(DB::table('labels')->where('workspace_id', $ws)),
            'geschaefte' => $rows(DB::table('affairs')->whereIn('affairs.id', $ids['affairs'])
                ->leftJoin('official_affairs', 'official_affairs.id', '=', 'affairs.official_affair_id')
                ->select('affairs.*', 'official_affairs.short_number as official_short_number')),
            'geschaeft_labels' => $rows(DB::table('affair_label')->whereIn('affair_id', $ids['affairs'])),
            'paten' => $rows(DB::table('affair_member_owners')->whereIn('affair_id', $ids['affairs'])),
            'entscheide' => $rows(DB::table('votes')->whereIn('id', $ids['votes'])),
            'szenarien' => $rows(DB::table('scenarios')->whereIn('id', $ids['scenarios'])),
            'einschaetzungen' => $rows(DB::table('assessments')->whereIn('scenario_id', $ids['scenarios'])),
            'verlauf' => $rows(DB::table('assessment_events')->whereIn('scenario_id', $ids['scenarios'])),
            'resultate' => $rows(DB::table('results')->whereIn('results.affair_id', $ids['affairs'])->whereNull('results.deleted_at')
                ->join('official_votes', 'official_votes.id', '=', 'results.official_vote_id')
                ->select('results.*', 'official_votes.council', 'official_votes.voted_at', 'official_votes.yes_count', 'official_votes.no_count', 'official_votes.abstain_count', 'official_votes.absent_count')),
            'kommentare' => $rows(DB::table('comments')->where('workspace_id', $ws)->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('affair_id')->orWhereIn('affair_id', $ids['affairs']))
                ->where(fn ($q) => $q->whereNull('context_vote_id')->orWhereNotIn('context_vote_id', $ids['committeeVotes']))),
            'aufgaben' => $rows(DB::table('tasks')->where('workspace_id', $ws)
                ->where(fn ($q) => $q->whereNull('affair_id')->orWhereIn('affair_id', $ids['affairs']))
                ->where(fn ($q) => $q->whereNull('vote_id')->orWhereIn('vote_id', $ids['votes']))),
            'dokumente' => $rows(DB::table('affair_documents')->whereIn('affair_id', $ids['affairs'])),
            'kreise' => $rows(DB::table('circles')->where('workspace_id', $ws)),
            'kreis_kommissionen' => $rows(DB::table('circle_committee')->join('circles', 'circles.id', '=', 'circle_committee.circle_id')
                ->join('committees', 'committees.id', '=', 'circle_committee.committee_id')
                ->where('circles.workspace_id', $ws)->select('circle_committee.circle_id', 'committees.abbreviation', 'committees.name_de')),
            'kreis_mitglieder' => $rows(DB::table('circle_user')->join('circles', 'circles.id', '=', 'circle_user.circle_id')
                ->where('circles.workspace_id', $ws)->select('circle_user.*')),
            'einladungen' => $rows(DB::table('workspace_invitations')->where('workspace_id', $ws)),
            'einladungslinks' => $rows(DB::table('invite_links')->where('workspace_id', $ws)),
            'gaeste' => $rows(DB::table('guests')->where('workspace_id', $ws)),
        ];

        // The members of parliament referred to, so the IDs above can be read.
        $people = (new Collection([...$tables['einschaetzungen'], ...$tables['verlauf'], ...$tables['paten'], ...$tables['aufgaben']]))
            ->pluck('person_id')
            ->merge((new Collection($tables['kommentare']))->where('commentable_type', 'person')->pluck('commentable_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $tables['ratsmitglieder'] = $rows(DB::table('people')->whereIn('id', $people)->select('id', 'person_number', 'first_name', 'last_name'));

        return $tables;
    }

    /**
     * Uploaded files, and text documents as Markdown and JSON.
     *
     * @param  list<string>  $affairs
     */
    private function documents(ZipArchive $zip, array $affairs): void
    {
        AffairDocument::query()->withoutGlobalScopes()->whereIn('affair_id', $affairs)->with('media')
            ->each(function (AffairDocument $document) use ($zip) {
                $name = Str::slug($document->title) ?: 'dokument';
                $folder = "dokumente/{$document->id}-{$name}";

                if ($document->isText()) {
                    $zip->addFromString("{$folder}.md", TiptapMarkdown::convert($document->body_json ?? []));
                    $zip->addFromString("{$folder}.json", (string) json_encode($document->body_json ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

                    return;
                }

                $media = $document->file();
                if ($media !== null && is_file($media->getPath())) {
                    $zip->addFile($media->getPath(), "{$folder}/{$media->file_name}");
                }
            });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new RuntimeException('Cannot write CSV.');
        }

        if ($rows !== []) {
            fputcsv($out, array_keys($rows[0]), escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_array($v) || is_object($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, $row), escape: '');
            }
        }

        rewind($out);
        // With a BOM, so spreadsheet programs read the umlauts right.
        $csv = "\u{FEFF}".stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
