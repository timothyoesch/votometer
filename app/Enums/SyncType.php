<?php

namespace App\Enums;

enum SyncType: string
{
    case Members = 'members';
    case Topics = 'topics';
    case Portraits = 'portraits';
    case Affairs = 'affairs';

    public function label(): string
    {
        return __("parliament.sync.types.{$this->value}");
    }
}
