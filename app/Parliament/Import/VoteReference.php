<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use Normalizer;

/**
 * A vote as the Amtliches Bulletin names it, read from whatever people copy
 * there (D-083):
 *
 * - the text of the link to the voting record, alone or within a passage:
 *   "namentlich - nominatif: 25.059/31147"
 * - the address of that link, a PDF:
 *   https://www.parlament.ch/poly/Abstimmung/52/out/vote_52_31147.pdf (NR)
 *   https://www.parlament.ch/poly/AbstimmungSR/52/out/Abstimmung_52_8620.pdf (SR)
 * - the name of that PDF, or only the number after the slash
 *
 * Only the digits are used; a pasted address is never opened.
 */
final readonly class VoteReference
{
    /** Today's numbers have up to 5 digits. */
    private const int MAX_DIGITS = 6;

    /**
     * @param  string|null  $shortNumber  affair, e.g. "25.059"; null if the text doesn't name it
     * @param  string  $number  registration number, e.g. "31147"
     * @param  Council|null  $council  only an address says which one
     */
    private function __construct(
        public ?string $shortNumber,
        public string $number,
        public ?Council $council,
    ) {}

    /**
     * @throws VoteReferenceException
     */
    public static function parse(string $input): self
    {
        $text = self::clean($input);

        if ($text === '') {
            throw new VoteReferenceException('empty');
        }

        [$text, $fromLinks, $otherLink] = self::takeLinks($text);

        preg_match_all('#(?<![\d.])(\d{2}\.\d{3,4})\s*/\s*(\d++)(?!\.\d)#', $text, $pairs, PREG_SET_ORDER);
        $found = [...array_map(fn (array $pair) => new self($pair[1], self::number($pair[2]), null), $pairs), ...$fromLinks];

        if ($found !== []) {
            return self::single($found);
        }

        if ($otherLink) {
            throw new VoteReferenceException('wrong_link');
        }

        if (preg_match('/^\d+$/', $text) === 1) {
            return new self(null, self::number($text), null);
        }

        if (preg_match('#(?<![\d.])(\d{2}\.\d{3,4})(?![\d.])#', $text, $affair) === 1) {
            throw new VoteReferenceException('number_missing', ['affair' => $affair[1]]);
        }

        throw new VoteReferenceException('unreadable');
    }

    /**
     * As in the Bulletin, as far as known: "25.059/31147" or "31147".
     */
    public function label(): string
    {
        return $this->shortNumber === null ? $this->number : "{$this->shortNumber}/{$this->number}";
    }

    /**
     * Copied text brings invisible characters, special spaces and full-width
     * digits along.
     */
    private static function clean(string $input): string
    {
        $text = mb_check_encoding($input, 'UTF-8') ? (string) Normalizer::normalize($input, Normalizer::FORM_KC) : '';
        $text = (string) preg_replace('/\p{Cf}+/u', '', $text);
        $text = str_replace(["\u{2044}", "\u{2215}"], '/', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Takes the addresses out of the text, so their digits aren't mistaken for
     * a number.
     *
     * @return array{string, list<self>, bool} remaining text, votes found in addresses, whether there was any other address
     */
    private static function takeLinks(string $text): array
    {
        $found = [];
        $other = false;

        $rest = (string) preg_replace_callback('#(?:https?://|www\.|\bparlament\.ch/)[^\s<>"\')\]]+#i', function (array $match) use (&$found, &$other) {
            $record = '#^(?:https?://)?(?:www\.)?parlament\.ch/poly/Abstimmung(SR)?/\d+/out/(?:vote|Abstimmung)_\d+_(\d+)\.pdf(?:[?\#].*)?$#i';

            if (preg_match($record, rtrim($match[0], '.,;'), $parts) === 1) {
                $found[] = new self(null, self::number($parts[2]), $parts[1] === '' ? Council::NR : Council::SR);
            } else {
                $other = true;
            }

            return ' ';
        }, $text);

        // The file name alone, e.g. of the downloaded record.
        $rest = (string) preg_replace_callback('#\b(vote|Abstimmung)_\d+_(\d+)\.pdf\b#i', function (array $match) use (&$found) {
            $found[] = new self(null, self::number($match[2]), strtolower($match[1]) === 'vote' ? Council::NR : Council::SR);

            return ' ';
        }, $rest);

        return [trim($rest), $found, $other];
    }

    private static function number(string $digits): string
    {
        $number = ltrim($digits, '0');

        if ($number === '' || strlen($number) > self::MAX_DIGITS) {
            throw new VoteReferenceException('unreadable');
        }

        return $number;
    }

    /**
     * The text of a link and its address may come together; they name the same
     * vote then.
     *
     * @param  non-empty-list<self>  $found
     */
    private static function single(array $found): self
    {
        $affairs = array_values(array_unique(array_filter(array_map(fn (self $r) => $r->shortNumber, $found))));
        $numbers = array_values(array_unique(array_map(fn (self $r) => $r->number, $found)));
        $councils = array_values(array_unique(array_filter(array_map(fn (self $r) => $r->council, $found)), SORT_REGULAR));

        if (count($affairs) > 1 || count($numbers) > 1 || count($councils) > 1) {
            $labels = array_unique(array_map(fn (self $r) => $r->label(), $found));

            throw new VoteReferenceException('several', ['found' => implode(', ', $labels)]);
        }

        return new self($affairs[0] ?? null, $numbers[0], $councils[0] ?? null);
    }
}
