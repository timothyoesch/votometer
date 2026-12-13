<?php

namespace App\Enums;

enum DocumentKind: string
{
    use HasOptions;

    case Fahne = 'fahne';
    case Bericht = 'bericht';
    case Faktenblatt = 'faktenblatt';
    case Other = 'other';

    public function label(): string
    {
        return __("affairs.documents.kinds.{$this->value}");
    }
}
