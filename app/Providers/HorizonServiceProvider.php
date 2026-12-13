<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * Horizon (/horizon) is for super admins only, in every environment.
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Unlike Horizon's default, "local" does not open the dashboard to everyone.
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(fn ($request) => Gate::check('viewHorizon', [$request->user()]));
    }

    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user !== null
            && $user->is_super_admin
            && ! $user->isDeactivated());
    }
}
