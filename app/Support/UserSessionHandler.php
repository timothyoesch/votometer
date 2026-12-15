<?php

namespace App\Support;

use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\Auth;

/**
 * Database sessions whose `user_id` is always a row in `users`. Laravel stores
 * the ID of the default guard, which on guest pages is a guest's UUID (D-075).
 */
class UserSessionHandler extends DatabaseSessionHandler
{
    protected function userId()
    {
        return Auth::guard('web')->id();
    }
}
