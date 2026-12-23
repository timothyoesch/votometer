<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Parliament\OfficialChange;
use App\Models\Public\Subscription;
use App\Notifications\Public\SubscriptionConfirmation;
use App\Parliament\Public\PublicAffairs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * E-mail subscriptions to a Geschäft (D-109): double opt-in, only the
 * address and the Geschäft, a honeypot and rate limits instead of a captcha.
 * The answer is always the same, so nobody learns who has subscribed.
 */
class SubscriptionController extends Controller
{
    public function store(Request $request, string $shortNumber, PublicAffairs $affairs): RedirectResponse
    {
        $affair = $affairs->stored($shortNumber) ?? abort(404);
        // The honeypot: people don't see it, bots fill it in. They get the usual answer.
        if (filled($request->input('website'))) {
            return self::sent();
        }

        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);

        $email = mb_strtolower(trim($data['email']));
        // At most one e-mail per address and Geschäft every ten minutes.
        $key = 'public-subscribe:'.sha1($email.'|'.$affair->id);

        if (! RateLimiter::tooManyAttempts($key, 1)) {
            RateLimiter::hit($key, 600);
            $subscription = Subscription::query()->firstOrNew(['email' => $email, 'official_affair_id' => $affair->id]);

            if ($subscription->confirmed_at === null) {
                $token = $subscription->newToken();
                $subscription->save();
                Notification::route('mail', $email)->notify(new SubscriptionConfirmation($affair, $token));
            }
        }

        return self::sent();
    }

    /**
     * Always the same answer: nobody learns who has subscribed.
     */
    private static function sent(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.subscribe.sent')]);

        return back();
    }

    public function confirmShow(string $token): Response
    {
        $subscription = Subscription::findByToken($token) ?? abort(404);

        return Inertia::render('public/Subscription', [
            'action' => 'confirm',
            'done' => $subscription->confirmed_at !== null,
            'affair' => ['shortNumber' => $subscription->affair->short_number, 'title' => $subscription->affair->title_de],
            'url' => route('public.subscriptions.confirm.store', $token),
        ]);
    }

    public function confirm(string $token): RedirectResponse
    {
        $subscription = Subscription::findByToken($token) ?? abort(404);

        if ($subscription->confirmed_at === null) {
            // From now on: only changes after this moment.
            $subscription->forceFill([
                'confirmed_at' => now(),
                'last_change_id' => (int) OfficialChange::query()->where('official_affair_id', $subscription->official_affair_id)->max('id'),
            ])->save();
        }

        return to_route('public.subscriptions.confirm', $token);
    }

    /**
     * The signed link in every e-mail (D-109); valid as long as the subscription.
     */
    public static function unsubscribeUrl(Subscription $subscription): string
    {
        return URL::signedRoute('public.subscriptions.unsubscribe', ['subscription' => $subscription->id]);
    }

    public function unsubscribeShow(int $subscription): Response
    {
        $found = Subscription::query()->find($subscription);

        return Inertia::render('public/Subscription', [
            'action' => 'unsubscribe',
            'done' => $found === null,
            'affair' => $found === null ? null : ['shortNumber' => $found->affair->short_number, 'title' => $found->affair->title_de],
            'url' => URL::signedRoute('public.subscriptions.unsubscribe.store', ['subscription' => $subscription]),
        ]);
    }

    public function unsubscribe(int $subscription): RedirectResponse
    {
        Subscription::query()->whereKey($subscription)->delete();

        return redirect()->to(URL::signedRoute('public.subscriptions.unsubscribe', ['subscription' => $subscription]));
    }
}
