<?php

namespace App\Enums;

enum OrganisationKind: string
{
    case Ngo = 'ngo';
    case MpOffice = 'mp_office';
    case ParlGroup = 'parl_group';
    case Other = 'other';

    public function label(): string
    {
        return __("organisations.kinds.{$this->value}");
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
