<?php

namespace App\Enums;

/**
 * How a contact with a member happened (PLAN.md §7.2).
 */
enum ContactChannel: string
{
    use HasOptions;

    case Conversation = 'conversation';
    case Phone = 'phone';
    case Email = 'email';
    case Lobby = 'lobby';
    case Event = 'event';
    case Other = 'other';

    public function label(): string
    {
        return __("comments.channels.{$this->value}");
    }
}
