<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The activation link a super admin copies for an account that was never
 * used (D-093): the person sets their password. Its own broker
 * («activation», 7 days), so reset tokens are untouched.
 */
class ActivationController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request, string $token): Response
    {
        return Inertia::render('auth/Activate', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'passwordRules' => PasswordRule::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        $user = User::query()->whereRaw('lower(email) = ?', [Str::lower($validated['email'])])->first();

        // A used account must not be taken over with an old link.
        if ($user === null || $user->isActivated() || $user->isDeactivated()) {
            if ($user !== null) {
                DB::table((string) config('auth.passwords.activation.table'))->where('email', $user->email)->delete();
            }

            throw ValidationException::withMessages(['email' => __('auth.activation.invalid')]);
        }

        $status = Password::broker('activation')->reset(
            ['email' => $user->email, 'token' => $validated['token'], 'password' => $validated['password']],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $user->markActivated();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('auth.activation.invalid')]);
        }

        Audit::log('user.activated', $user, ['via' => 'activation_link'], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('auth.activation.done')]);

        return to_route('login');
    }
}
