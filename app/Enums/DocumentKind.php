<?php

namespace App\Enums;

enum DocumentKind: string
{
    use HasOptions;

    case Fahne = 'fahne';
    case Bericht = 'bericht';
    case Faktenblatt = 'faktenblatt';
    case Other = 'other';
    // Written in Votometer, with versions (D-098).
    case Text = 'text';

    public function label(): string
    {
        return __("affairs.documents.kinds.{$this->value}");
    }
}
