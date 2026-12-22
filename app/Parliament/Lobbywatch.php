<?php

namespace App\Parliament;

/**
 * Labels for Lobbywatch.ch codes (D-100). Lobbywatch stores `art` and
 * `funktion_im_gremium` as lower-case codes without umlauts.
 */
final class Lobbywatch
{
    public const EFFECTIVENESS = ['hoch', 'mittel', 'tief'];

    private const KINDS = [
        'mitglied' => 'Mitglied',
        'vorstand' => 'Vorstand',
        'beirat' => 'Beirat',
        'taetig' => 'Tätig',
        'geschaeftsfuehrend' => 'Geschäftsführung',
        'gesellschafter' => 'Gesellschafter*in',
        'finanziell' => 'Finanziell beteiligt',
    ];

    private const FUNCTIONS = [
        'mitglied' => 'Mitglied',
        'praesident' => 'Präsident*in',
        'vizepraesident' => 'Vizepräsident*in',
    ];

    /**
     * «Vorstand, Präsident*in»; «Mitglied» once, not twice.
     */
    public static function role(?string $kind, ?string $function): ?string
    {
        $parts = array_values(array_unique(array_filter([
            $kind === null ? null : (self::KINDS[$kind] ?? ucfirst($kind)),
            $function === null ? null : (self::FUNCTIONS[$function] ?? ucfirst($function)),
        ])));

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * «ehrenamtlich», «bezahlt», «CHF 5’000 pro Jahr», or null if unknown.
     */
    public static function compensation(?int $chf): ?string
    {
        return match (true) {
            $chf === null => null,
            $chf === 0 => 'ehrenamtlich',
            $chf === 1 => 'bezahlt',
            default => 'CHF '.number_format($chf, 0, '.', '’').' pro Jahr',
        };
    }
}
