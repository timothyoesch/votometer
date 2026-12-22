<?php

namespace App\Enums;

/**
 * What changed in the official data of an affair (D-094).
 */
enum OfficialChangeKind: string
{
    case Status = 'status';
    case Title = 'title';
    case Texts = 'texts';
    case Bills = 'bills';
    case Resolution = 'resolution';
    case Result = 'result';

    public function label(): string
    {
        return __("parliament.changes.kinds.{$this->value}");
    }
}
