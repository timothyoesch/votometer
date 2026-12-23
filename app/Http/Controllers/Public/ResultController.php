<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Public\PublicPersonPresenter;
use App\Http\Presenters\Public\ResultViews;
use App\Jobs\Public\LoadPublicVoteJob;
use App\Models\Parliament\Person;
use App\Parliament\Public\PublicAffairs;
use App\Parliament\Public\VoteKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public page of one official result (D-109), in all views of D-097.
 */
class ResultController extends Controller
{
    public function __construct(private readonly PublicAffairs $affairs, private readonly ResultViews $views) {}

    public function show(Request $request, string $shortNumber, string $key): Response|RedirectResponse
    {
        $vote = VoteKey::parse($key) ?? abort(404);
        $affair = $this->affairs->stored($shortNumber);

        if ($affair === null) {
            return to_route('public.affairs.show', $shortNumber);
        }

        $official = $this->affairs->storedVote($affair, $vote);
        $throttled = false;

        if ($official === null && ! Cache::has("public:vote-missing:{$vote}")) {
            $throttled = ! PublicLoads::allow($request);
            if (! $throttled) {
                LoadPublicVoteJob::dispatch($shortNumber, (string) $vote);
                $official = $this->affairs->storedVote($affair, $vote);
            }
        }

        $base = [
            'affair' => ['shortNumber' => $affair->short_number, 'title' => $affair->title_de, 'url' => route('public.affairs.show', $shortNumber)],
            'key' => (string) $vote,
        ];

        if ($official === null) {
            abort_if(Cache::has("public:vote-missing:{$vote}"), 404);

            return Inertia::render('public/Result', [...$base, 'result' => null, 'state' => $throttled ? 'throttled' : 'loading']);
        }

        return Inertia::render('public/Result', [
            ...$base,
            'state' => 'ready',
            'result' => [
                'council' => $official->council->value,
                'votedAt' => $official->voted_at?->toIso8601String(),
                'subject' => $official->subject,
                'meaningYes' => $official->meaning_yes,
                'meaningNo' => $official->meaning_no,
                'number' => $official->registration_number,
                'yes' => (int) $official->yes_count,
                'no' => (int) $official->no_count,
                'abstain' => (int) $official->abstain_count,
                'absent' => (int) $official->absent_count,
                'source' => $official->source,
            ],
            // List, Fraktion, Kanton, Kommission and Sitzplan (D-097); members link to their page.
            ...$this->views->views($official, fn (Person $person) => PublicPersonPresenter::portrait($person)),
        ])->withViewData(['publicMeta' => PublicLoads::meta(
            "{$affair->short_number}: ".($official->subject ?? __('public.result.title')),
            __('public.meta.result', ['number' => $affair->short_number, 'title' => $affair->title_de, 'yes' => (int) $official->yes_count, 'no' => (int) $official->no_count]),
            route('public.results.show', [$shortNumber, (string) $vote]),
        )]);
    }

    /**
     * A result without its Geschäft (from a member page): finds the Geschäft.
     */
    public function resolve(Request $request, string $key): RedirectResponse
    {
        $vote = VoteKey::parse($key) ?? abort(404);
        abort_unless(Cache::has("public:vote-affair:{$vote}") || PublicLoads::allow($request), 429);

        $shortNumber = $this->affairs->shortNumberOf($vote) ?? abort(404);

        return to_route('public.results.show', [$shortNumber, (string) $vote]);
    }
}
