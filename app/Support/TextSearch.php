<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Case- and accent-insensitive search in SQL, as in the browser
 * (`resources/js/lib/search.ts`, D-091): «zurich» and «zuerich» find
 * «Zürich». Every word must occur in one of the columns. PostgreSQL's
 * `translate()` folds the accents, so no extension is needed.
 */
final class TextSearch
{
    private const ACCENTED = 'àáâäãåçèéêëìíîïñòóôöõùúûüýÿÀÁÂÄÃÅÇÈÉÊËÌÍÎÏÑÒÓÔÖÕÙÚÛÜÝ';

    private const PLAIN = 'aaaaaaceeeeiiiinooooouuuuyyaaaaaaceeeeiiiinooooouuuuy';

    private const UMLAUTS = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue'];

    private const MAX_WORDS = 5;

    /**
     * The folded words of a query (at most five).
     *
     * @return list<string>
     */
    public static function words(string $query): array
    {
        $words = preg_split('/\s+/u', self::fold($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, self::MAX_WORDS);
    }

    public static function fold(string $text): string
    {
        return mb_strtolower(strtr($text, self::pairs()));
    }

    /**
     * @template TBuilder of Builder<*>|QueryBuilder
     *
     * @param  TBuilder  $query
     * @param  list<string>  $columns  trusted column names
     * @return TBuilder
     */
    public static function apply($query, array $columns, string $search)
    {
        foreach (self::words($search) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            // «ue» may stand for «ü»: only then the spelled-out form counts.
            $spelledOut = preg_match('/[aou]e/', $word) === 1;

            $query->where(function ($q) use ($columns, $like, $spelledOut) {
                foreach ($columns as $column) {
                    $q->orWhereRaw(self::folded($column).' like ?', [$like]);

                    if ($spelledOut) {
                        $q->orWhereRaw(self::folded(self::spellOut($column)).' like ?', [$like]);
                    }
                }
            });
        }

        return $query;
    }

    private static function folded(string $sql): string
    {
        return "lower(translate(coalesce({$sql}, ''), '".self::ACCENTED."', '".self::PLAIN."'))";
    }

    private static function spellOut(string $column): string
    {
        $sql = $column;
        foreach (self::UMLAUTS as $from => $to) {
            $sql = "replace({$sql}, '{$from}', '{$to}')";
        }

        return $sql;
    }

    /**
     * @return array<string, string>
     */
    private static function pairs(): array
    {
        return array_combine(mb_str_split(self::ACCENTED), mb_str_split(self::PLAIN));
    }
}
