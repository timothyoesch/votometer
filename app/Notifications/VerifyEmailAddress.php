<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Laravel's verification e-mail, sent from the queue: a mail server that is
 * down must not break the registration through a copied link (D-092).
 */
class VerifyEmailAddress extends VerifyEmail implements ShouldQueue
{
    use Queueable;
}
