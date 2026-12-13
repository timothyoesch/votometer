<?php

namespace App\Filament\Concerns;

/**
 * Groups resources under «Parlamentsdaten» in the admin navigation.
 */
trait ParliamentNavigation
{
    public static function getNavigationGroup(): ?string
    {
        return __('parliament.navigation_group');
    }
}
