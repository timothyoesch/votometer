<?php

namespace App\Http\Controllers\Public;

use App\Enums\Council;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Public\PublicPersonPresenter;
use App\Jobs\Public\LoadMemberVotesJob;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Parliament\InterestPresenter;
use App\Parliament\Public\MemberVotes;
use App\Parliament\Roster;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public member pages (D-109): who they are, how they voted in this
 * legislature (from the official sources, not from workspaces) and their
 * Interessenbindungen (D-100).
 */
class PersonController extends Controller
{
    public const int PER_PAGE = 50;

    public function index(Roster $roster): Response
    {
        $today = CarbonImmutable::today();
        $members = collect(Council::cases())
            ->flatMap(fn (Council $council) => $roster->members($council, $today))
            ->map(fn (CouncilMembership $m) => PublicPersonPresenter::item($m))
            ->sortBy(fn (array $m) => "{$m['lastName']} {$m['firstName']}", SORT_LOCALE_STRING)
            ->values();

        return Inertia::render('public/People', ['members' => $members])
            ->withViewData(['publicMeta' => PublicLoads::meta(__('public.people.title'), __('public.meta.people'), route('public.people.index'))]);
    }

    public function show(Request $request, int $personNumber, MemberVotes $votes): Response
    {
        $person = Person::query()->where('person_number', $personNumber)->firstOrFail();
        $council = $person->currentCouncilMembership?->council;

        return Inertia::render('public/Person', [
            'person' => PublicPersonPresenter::detail($person),
            // Loaded on demand; the list arrives with a partial reload.
            'votes' => fn () => $council === null ? null : $this->votes($request, $person, $council, $votes),
            'interests' => InterestPresenter::full($person),
        ])->withViewData(['publicMeta' => PublicLoads::meta(
            $person->full_name,
            __('public.meta.person', ['name' => $person->full_name, 'council' => $council?->label() ?? '–']),
            route('public.people.show', $personNumber),
        )]);
    }

    /**
     * @return array<string, mixed>
     */
    private function votes(Request $request, Person $person, Council $council, MemberVotes $votes): array
    {
        $rows = $votes->cached($person, $council);
        $throttled = false;

        if ($rows === null && ! $votes->failed($person, $council)) {
            $throttled = ! PublicLoads::allow($request);
            if (! $throttled) {
                LoadMemberVotesJob::dispatch($person->id, $council);
                $rows = $votes->cached($person, $council);
            }
        }

        if ($rows === null) {
            return ['state' => $votes->failed($person, $council) ? 'failed' : ($throttled ? 'throttled' : 'loading')];
        }

        $decision = (string) $request->query('entscheid', '');
        $filtered = $decision === '' ? $rows : array_values(array_filter($rows, fn (array $r) => $r['decision'] === $decision));
        $pages = max(1, (int) ceil(count($filtered) / self::PER_PAGE));
        $page = min($pages, max(1, (int) $request->query('seite', 1)));

        return [
            'state' => 'ready',
            'total' => count($rows),
            'counts' => array_count_values(array_column($rows, 'decision')),
            'filter' => $decision,
            'page' => $page,
            'pages' => $pages,
            'rows' => array_map(fn (array $r) => [
                ...$r,
                'url' => $r['shortNumber'] !== null
                    ? route('public.results.show', [$r['shortNumber'], $r['key']])
                    : route('public.results.resolve', $r['key']),
            ], array_slice($filtered, ($page - 1) * self::PER_PAGE, self::PER_PAGE)),
        ];
    }
}
