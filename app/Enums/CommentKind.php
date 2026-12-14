<?php

namespace App\Enums;

enum CommentKind: string
{
    use HasOptions;

    case Note = 'note';
    case ContactLog = 'contact_log';

    public function label(): string
    {
        return __("comments.kinds.{$this->value}");
    }
}
