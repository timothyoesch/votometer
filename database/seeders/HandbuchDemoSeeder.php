<?php

namespace Database\Seeders;

use App\Actions\Affairs\ImportAffair;
use App\Actions\Workspaces\CreateWorkspace;
use App\Comments\CommentService;
use App\Documents\TextDocuments;
use App\Enums\AssessmentSource;
use App\Enums\CommentKind;
use App\Enums\Confidence;
use App\Enums\ContactChannel;
use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OfficialDecision;
use App\Enums\OurPosition;
use App\Enums\Stance;
use App\Enums\VoteKind;
use App\Enums\WorkspaceRole;
use App\Guests\GuestService;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\InviteLink;
use App\Models\Label;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Roster;
use App\Support\CurrentWorkspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioService;
use Carbon\CarbonImmutable;
use Faker\Factory as Faker;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\FakeParliament;

/**
 * Example data for the screenshots in the Handbuch (D-066). Members of
 * parliament come from the recorded test fixtures (real parl groups, cantons
 * and seats), but every person gets an invented name and no portrait, so no
 * stance in the Handbuch belongs to a real person.
 *
 * Runs only against a database named "handbuch":
 *   ddev exec "DB_DATABASE=handbuch php artisan migrate:fresh --seed --seeder=HandbuchDemoSeeder"
 * See scripts/handbuch/README.md.
 */
class HandbuchDemoSeeder extends Seeder
{
    public const string DATABASE = 'handbuch';

    public const string PASSWORD = 'handbuch';

    private Generator $faker;

    public function run(): void
    {
        if (DB::connection()->getDatabaseName() !== self::DATABASE) {
            throw new RuntimeException('HandbuchDemoSeeder renames every member of parliament. It only runs against the database "'.self::DATABASE.'".');
        }

        $this->faker = Faker::create('de_CH');
        $this->faker->seed(2026);
        mt_srand(2026);

        FakeParliament::make()->fake();
        SyncTopicsJob::dispatchSync();
        SyncParliamentMembersJob::dispatchSync();
        $this->inventNames();

        [$owner, $lea, $sara, $jonas] = $this->users();

        $workspace = app(CreateWorkspace::class)->handle($owner, 'Allianz Tierversuche (Beispiel)');
        $workspace->addMember($lea, WorkspaceRole::Editor);
        $workspace->addMember($sara, WorkspaceRole::Editor);
        $workspace->addMember($jonas, WorkspaceRole::Viewer);
        app(CurrentWorkspace::class)->set($workspace);
        $lea->forceFill(['current_workspace_id' => $workspace->id])->save();

        $labels = $this->labels($workspace);

        $affair = app(ImportAffair::class)->handle($workspace, $lea, '21.426');
        $briefing = app(TextDocuments::class)->create($affair, 'Briefing', ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [['type' => 'text', 'text' => 'Kernanliegen']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Mehr Geld und klare Anreize für Methoden, die Tierversuche ersetzen. Wir unterstützen die Vorlage der Kommission.']]],
        ]], $lea);
        app(TextDocuments::class)->pin($briefing, $lea);
        $affair->labels()->sync([$labels['Kernanliegen'], $labels['Frühjahrssession']]);
        $this->hideRealNames($affair);

        $nr = $this->vote($workspace, $affair, $lea, Council::NR, 'Gesamtabstimmung', '2027-03-04', 1);
        $sr = $this->vote($workspace, $affair, $lea, Council::SR, 'Gesamtabstimmung', '2027-03-16', 2);

        $this->assessNationalrat($nr, $lea);
        $this->assessStaenderat($sr, $sara);
        $this->scenarios($nr, $lea);
        $mine = $this->owners($workspace, $affair, $nr, [$lea, $sara]);
        $this->comments($workspace, $affair, $nr, $mine, $lea, $sara, $owner);
        app(ScenarioService::class)->verify(app(ScenarioRoster::class)->mainScenario($nr), 'Mit der Kerngruppe am Montag durchgegangen.', $lea);

        $this->guests($affair, $lea);

        $this->manualAffairs($workspace, $lea, $labels);
        // Last: it uses random numbers, and the names and stances above should stay the same.
        $this->voteWithResult($workspace, $affair, $lea);

        app(CurrentWorkspace::class)->forget();
    }

    /**
     * @return array{User, User, User, User}
     */
    private function users(): array
    {
        $make = fn (string $name, string $email, bool $twoFactor = false) => User::factory()
            ->when($twoFactor, fn ($factory) => $factory->withTwoFactor())
            ->create(['name' => $name, 'email' => $email, 'password' => self::PASSWORD]);

        return [
            $make('Marco Keller', 'marco.keller@example.ch', true),
            $make('Lea Brunner', 'lea.brunner@example.ch'),
            $make('Sara Meier', 'sara.meier@example.ch'),
            $make('Jonas Frei', 'jonas.frei@example.ch'),
        ];
    }

    private function inventNames(): void
    {
        $fakers = [];
        foreach (['de' => 'de_CH', 'fr' => 'fr_CH', 'it' => 'it_CH'] as $language => $locale) {
            $fakers[$language] = Faker::create($locale);
            $fakers[$language]->seed(2026);
        }

        // Name in the language of the canton (D-048), so the list reads like the real one.
        $languageOf = [];
        foreach ((array) config('votometer.parliament.canton_languages') as $language => $cantons) {
            foreach ($cantons as $canton) {
                $languageOf[$canton] = $language;
            }
        }
        $cantonOf = CouncilMembership::query()->with('canton')->get()
            ->mapWithKeys(fn (CouncilMembership $membership) => [$membership->person_id => $membership->canton?->abbreviation]);

        Person::query()->orderBy('id')->each(function (Person $person) use ($fakers, $languageOf, $cantonOf) {
            $faker = $fakers[$languageOf[$cantonOf[$person->id] ?? ''] ?? 'de'];
            $person->forceFill([
                'first_name' => $person->gender === 'f' ? $faker->firstNameFemale() : $faker->firstNameMale(),
                'last_name' => $faker->lastName(),
                'official_name' => null,
                'birth_date' => null,
                'portrait_path' => null,
                'raw' => null,
            ])->save();
        });
    }

    /**
     * The real submitter's name would sit next to invented members.
     */
    private function hideRealNames(Affair $affair): void
    {
        OfficialAffair::query()->whereKey($affair->official_affair_id)->update([
            'submitted_by' => $this->faker->lastName().' '.$this->faker->firstNameFemale(),
        ]);
    }

    /**
     * @return array<string, string> name => id
     */
    private function labels(Workspace $workspace): array
    {
        $ids = [];
        foreach (['Kernanliegen' => '#DC2626', 'Frühjahrssession' => '#2563EB', 'Beobachten' => '#475569', 'Budget' => '#D97706'] as $name => $color) {
            $label = new Label(['name' => $name, 'color' => $color]);
            $label->workspace_id = $workspace->id;
            $label->save();
            $ids[$name] = $label->id;
        }

        return $ids;
    }

    private function vote(Workspace $workspace, Affair $affair, User $by, Council $council, string $title, string $date, int $position, VoteKind $kind = VoteKind::Gesamt): Vote
    {
        $vote = new Vote([
            'council' => $council,
            'title' => $title,
            'kind' => $kind,
            'planned_date' => $date,
            'roster_date' => FakeParliament::FIXTURE_DAY,
            'our_position' => OurPosition::Yes,
            'majority_rule' => MajorityRule::Simple,
        ]);
        $vote->workspace_id = $workspace->id;
        $vote->affair_id = $affair->id;
        $vote->created_by = $by->id;
        $vote->position = $position;
        $vote->save();

        return $vote;
    }

    /**
     * Invented stances by parl group, with some members off the line.
     */
    private function assessNationalrat(Vote $vote, User $by): void
    {
        $lines = [
            'S' => ['yes' => 90, 'lean_yes' => 10],
            'G' => ['yes' => 95, 'unknown' => 5],
            'GL' => ['yes' => 50, 'lean_yes' => 35, 'unknown' => 15],
            'M-E' => ['lean_yes' => 30, 'unknown' => 40, 'abstain' => 10, 'lean_no' => 20],
            'RL' => ['lean_no' => 35, 'unknown' => 35, 'no' => 20, 'lean_yes' => 10],
            'V' => ['no' => 85, 'lean_no' => 10, 'unknown' => 5],
        ];

        $this->assess($vote, $by, $lines);
    }

    private function assessStaenderat(Vote $vote, User $by): void
    {
        $lines = [
            'S' => ['yes' => 100],
            'G' => ['yes' => 100],
            'GL' => ['lean_yes' => 100],
            'M-E' => ['unknown' => 70, 'lean_yes' => 30],
            'RL' => ['unknown' => 60, 'lean_no' => 40],
            'V' => ['no' => 60, 'unknown' => 40],
        ];

        $this->assess($vote, $by, $lines);
    }

    /**
     * A past vote with an invented official result: most members as expected,
     * some not (Phase 6).
     */
    private function voteWithResult(Workspace $workspace, Affair $affair, User $by): void
    {
        $votedAt = CarbonImmutable::parse('2026-12-10 10:42');
        $vote = $this->vote($workspace, $affair, $by, Council::NR, 'Eintreten', '2026-12-10', 3, VoteKind::Eintreten);
        $this->assessNationalrat($vote, $by);
        $this->scenarios($vote, $by);

        $main = app(ScenarioRoster::class)->mainScenario($vote);
        $president = app(Roster::class)->president(Council::NR, $vote->roster_date)?->person_id;

        $official = OfficialVote::query()->create([
            'council' => Council::NR, 'source' => 'odata', 'source_id' => 'handbuch', 'voted_at' => $votedAt,
            'official_affair_id' => $affair->official_affair_id, 'subject' => 'Eintreten',
            'meaning_yes' => 'Antrag der Mehrheit (Eintreten)', 'meaning_no' => 'Antrag der Minderheit (Nichteintreten)',
        ]);

        foreach ($main->assessments()->orderBy('person_id')->get() as $assessment) {
            $likely = match ($assessment->stance) {
                Stance::Yes => ['yes' => 94, 'excused' => 4, 'no' => 2],
                Stance::LeanYes => ['yes' => 78, 'no' => 10, 'abstain' => 8, 'absent' => 4],
                Stance::LeanNo => ['no' => 72, 'yes' => 18, 'abstain' => 6, 'absent' => 4],
                Stance::No => ['no' => 95, 'excused' => 3, 'yes' => 2],
                default => ['yes' => 52, 'no' => 40, 'abstain' => 5, 'absent' => 3],
            };
            $official->votings()->create([
                'person_id' => $assessment->person_id,
                'decision' => $assessment->person_id === $president ? OfficialDecision::President : OfficialDecision::from($this->weighted($likely)),
            ]);
        }

        $counts = $official->votings()->toBase()->selectRaw('decision, count(*) as n')->groupBy('decision')->pluck('n', 'decision');
        $official->update([
            'yes_count' => $counts['yes'] ?? 0, 'no_count' => $counts['no'] ?? 0, 'abstain_count' => $counts['abstain'] ?? 0,
            'absent_count' => ($counts['absent'] ?? 0) + ($counts['excused'] ?? 0),
        ]);

        // The expectations are older than the vote.
        $scenarios = $vote->scenarios()->pluck('id');
        Scenario::query()->whereIn('id', $scenarios)->update(['created_at' => $votedAt->subDays(9)]);
        DB::table('assessment_events')->whereIn('scenario_id', $scenarios)->update(['created_at' => $votedAt->subDays(3)]);
        $result = new Result(['title' => 'Eintreten', 'majority_rule' => $vote->majority_rule]);
        $result->workspace_id = $workspace->id;
        $result->affair_id = $affair->id;
        $result->official_vote_id = $official->id;
        $result->created_by = $by->id;
        $result->save();
        Vote::query()->whereKey($vote->id)->update(['result_id' => $result->id]);
    }

    /**
     * @param  array<string, array<string, int>>  $lines  parl group => stance => weight
     */
    private function assess(Vote $vote, User $by, array $lines): void
    {
        $scenario = app(ScenarioRoster::class)->mainScenario($vote, $by);
        $changes = [];

        foreach (app(Roster::class)->members($vote->council, $vote->roster_date) as $membership) {
            $group = $membership->person->parlGroupMemberships->first()?->parlGroup?->abbreviation;
            $stance = $this->pick($lines[$group] ?? ['unknown' => 100]);

            if ($stance === Stance::Unknown) {
                continue;
            }

            $firm = in_array($stance, [Stance::Yes, Stance::No], true);
            $changes[] = new AssessmentChange(
                $membership->person_id,
                $stance,
                confidence: $firm ? Confidence::High : $this->faker->randomElement([Confidence::Medium, Confidence::Low]),
                source: $firm ? AssessmentSource::Fraktion : $this->faker->randomElement([AssessmentSource::Indirect, AssessmentSource::History, AssessmentSource::Guess]),
            );
        }

        app(AssessmentService::class)->apply($scenario, $changes, $by);
    }

    /**
     * @param  array<string, int>  $weights
     */
    private function pick(array $weights): Stance
    {
        return Stance::from($this->weighted($weights));
    }

    /**
     * @param  array<string, int>  $weights
     */
    private function weighted(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $stance => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $stance;
            }
        }

        return (string) array_key_last($weights);
    }

    private function scenarios(Vote $vote, User $by): void
    {
        $main = app(ScenarioRoster::class)->mainScenario($vote);
        $service = app(ScenarioService::class);

        $pessimistic = $service->create(
            $vote,
            'Pessimistisch',
            $by,
            branchFrom: $main,
            description: 'Annahme: Wer noch unentschlossen ist, stimmt am Ende eher Nein.',
        );
        $doubtful = $main->assessments()
            ->whereIn('stance', [Stance::LeanYes->value, Stance::Unknown->value])
            ->limit(18)
            ->pluck('person_id');

        app(AssessmentService::class)->apply(
            $pessimistic,
            array_values($doubtful->map(fn (int $id) => new AssessmentChange($id, Stance::LeanNo, source: AssessmentSource::Guess))->all()),
            $by,
        );
    }

    /**
     * Pat*in for the open members, taking turns.
     *
     * @param  list<User>  $users
     * @return list<int> open members of the first user
     */
    private function owners(Workspace $workspace, Affair $affair, Vote $vote, array $users): array
    {
        $open = app(ScenarioRoster::class)->mainScenario($vote)->assessments()
            ->whereIn('stance', [Stance::Unknown->value, Stance::LeanYes->value, Stance::LeanNo->value])
            ->limit(24)
            ->pluck('person_id');

        $now = now();
        DB::table('affair_member_owners')->insert($open->values()->map(fn (int $personId, int $i) => [
            'workspace_id' => $workspace->id,
            'affair_id' => $affair->id,
            'person_id' => $personId,
            'user_id' => $users[$i % count($users)]->id,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());

        return array_values(array_map(intval(...), $open->values()->filter(fn (int $personId, int $i) => $i % count($users) === 0)->all()));
    }

    /**
     * @param  list<int>  $mine  members Lea is responsible for
     */
    private function comments(Workspace $workspace, Affair $affair, Vote $vote, array $mine, User $lea, User $sara, User $marco): void
    {
        $service = app(CommentService::class);
        $main = app(ScenarioRoster::class)->mainScenario($vote);
        $open = collect($mine);

        $first = $service->create($workspace, $affair, 'affair', $affair->id, $this->doc('Die Kommission hat die Vorlage mit 14 zu 9 Stimmen angenommen. Jetzt geht es um die Mitte und die FDP.'), CommentKind::Note, $marco);
        $service->create($workspace, $affair, 'affair', $affair->id, $this->doc('Ich übernehme die Mitte-Leute aus der Romandie, Sara die aus der Zentralschweiz.'), CommentKind::Note, $lea, parent: $first);
        $service->create($workspace, $affair, 'vote', $vote->id, $this->doc('Stand nach der Fraktionssitzung: die FDP lässt Stimmfreigabe zu. Das ist unsere Chance.'), CommentKind::Note, $sara);
        $service->create($workspace, $affair, 'scenario', $main->id, $this->doc('Hauptszenario mit der Kerngruppe abgeglichen.'), CommentKind::Note, $lea);

        if ($open->count() >= 2) {
            $service->create(
                $workspace, $affair, 'person', (string) $open[0],
                $this->doc('Kurz in der Wandelhalle gesprochen. Findet das Anliegen richtig, will aber die Kosten sehen. Wir schicken ihr das Faktenblatt.'),
                CommentKind::ContactLog, $lea,
                contact: ['date' => now()->subDays(2)->toDateString(), 'channel' => ContactChannel::Lobby, 'stance' => Stance::LeanYes, 'vote' => $vote],
            );
            $service->create(
                $workspace, $affair, 'person', (string) $open[1],
                $this->doc('Telefonat: bleibt skeptisch, will sich aber nicht gegen die Fraktion stellen.'),
                CommentKind::ContactLog, $sara,
                contact: ['date' => now()->subDay()->toDateString(), 'channel' => ContactChannel::Phone, 'stance' => Stance::LeanNo, 'vote' => $vote],
            );
            $service->create($workspace, null, 'person', (string) $open[0], $this->doc('Interessiert sich seit Jahren für Forschungspolitik. Am besten über die Hochschulen ansprechen.'), CommentKind::Note, $marco);
        }

        // Spread the comments over the last days, oldest first.
        Comment::query()->orderBy('created_at')->get()->each(function (Comment $comment, int $i) {
            // Two a day, in working hours.
            $at = CarbonImmutable::today()->subDays(4 - intdiv($i, 2))->setTime(9 + ($i % 2) * 5, 10 + $i * 7);
            $comment->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
        });
    }

    private function guests(Affair $affair, User $by): void
    {
        $service = app(GuestService::class);
        $links = [
            ['Büro Nationalrätin Muster', WorkspaceRole::Editor, 5, ['Petra Huber', 'Yves Rochat']],
            ['Freiwillige', WorkspaceRole::Viewer, null, ['Nina Graf']],
        ];
        foreach ($links as [$label, $role, $maxUses, $names]) {
            ['link' => $link] = $service->createLink($affair, $by, $label, $role, $maxUses, null);
            foreach ($names as $name) {
                $service->join($link, $name, InviteLink::newToken());
            }
        }
    }

    /**
     * @param  array<string, string>  $labels
     */
    private function manualAffairs(Workspace $workspace, User $by, array $labels): void
    {
        foreach ([
            ['Budget 2027: Kredit für das 3R-Kompetenzzentrum', ['Budget', 'Frühjahrssession']],
            ['Revision Tierschutzverordnung (Vernehmlassung)', ['Beobachten']],
        ] as [$title, $names]) {
            $affair = new Affair(['title' => $title]);
            $affair->workspace_id = $workspace->id;
            $affair->created_by = $by->id;
            $affair->save();
            $affair->labels()->sync(array_map(fn (string $name) => $labels[$name], $names));
        }
    }

    /**
     * A Tiptap document with one paragraph.
     *
     * @return array<string, mixed>
     */
    private function doc(string $text): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    }
}
