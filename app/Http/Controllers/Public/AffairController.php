<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Public\PublicAffairPresenter;
use App\Jobs\Public\LoadPublicAffairJob;
use App\Parliament\Public\PublicAffairs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Public page of any Geschäft (D-109): loaded on demand if not stored, so its
 * existence reveals nothing about workspaces. Official tables only.
 */
class AffairController extends Controller
{
    public function __construct(private readonly PublicAffairs $affairs) {}

    /**
     * The search page (D-109); with a number, straight to the Geschäft.
     */
    public function lookup(Request $request): Response|RedirectResponse
    {
        if (! $request->has('nummer')) {
            return Inertia::render('public/Search')->withViewData(['publicMeta' => PublicLoads::meta(
                __('public.search.title'),
                __('public.meta.search'),
                route('public.lookup'),
            )]);
        }

        $number = trim((string) $request->query('nummer', ''));

        if (preg_match('/^'.PublicAffairs::SHORT_NUMBER.'$/', $number) !== 1) {
            return back()->withErrors(['nummer' => __('public.lookup.invalid')]);
        }

        return to_route('public.affairs.show', $number);
    }

    public function show(Request $request, string $shortNumber): Response|SymfonyResponse
    {
        $affair = $this->affairs->stored($shortNumber);
        $throttled = false;

        if ($affair === null && ! $this->affairs->missing($shortNumber) && ! Cache::has("public:affair-failed:{$shortNumber}")) {
            $throttled = ! PublicLoads::allow($request);
            if (! $throttled) {
                LoadPublicAffairJob::dispatch($shortNumber);
                // Done already when the queue runs synchronously.
                $affair = $this->affairs->stored($shortNumber);
            }
        } elseif ($affair !== null && ($this->affairs->isStale($affair) || $this->affairs->results($affair) === null) && PublicLoads::allow($request)) {
            // Shown at once; brought up to date in the background.
            LoadPublicAffairJob::dispatch($shortNumber);
        }

        if ($affair === null) {
            $missing = $this->affairs->missing($shortNumber);
            $page = Inertia::render('public/Affair', [
                'shortNumber' => $shortNumber,
                'affair' => null,
                'results' => null,
                'state' => match (true) {
                    $missing => 'missing',
                    Cache::has("public:affair-failed:{$shortNumber}") => 'failed',
                    $throttled => 'throttled',
                    default => 'loading',
                },
            ]);

            return $missing ? $page->toResponse($request)->setStatusCode(404) : $page;
        }

        $results = $this->affairs->results($affair);
        $detail = PublicAffairPresenter::detail($affair);

        return Inertia::render('public/Affair', [
            'shortNumber' => $shortNumber,
            'affair' => $detail,
            'results' => $results === null ? null : array_map(fn (array $row) => [
                ...$row,
                'url' => route('public.results.show', [$shortNumber, $row['key']]),
            ], $results),
            'state' => 'ready',
        ])->withViewData(['publicMeta' => PublicLoads::meta(
            "{$affair->short_number} {$affair->title_de}",
            __('public.meta.affair', ['number' => $affair->short_number, 'title' => $affair->title_de, 'status' => $affair->status ?? '–']),
            route('public.affairs.show', $shortNumber),
        )]);
    }
}
