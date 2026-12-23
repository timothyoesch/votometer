/**
 * Text matching for search fields: case- and accent-insensitive, so «zurich»
 * finds «Zürich». German umlauts may also be typed as «ae», «oe», «ue»
 * («zuerich»). Every word of the query must occur somewhere in the text.
 */

/**
 * An option of SearchableSelect. Options with a group are listed under it;
 * a description is shown below the label and found by the search too.
 */
export type SearchableOption = {
    value: string;
    label: string;
    group?: string;
    description?: string;
};

const UMLAUTS: Record<string, string> = { ä: 'ae', ö: 'oe', ü: 'ue' };

/** Lower case without accents: «Zürich» → «zurich». */
export function fold(text: string): string {
    return text
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '');
}

/** Lower case with umlauts written out: «Zürich» → «zuerich». */
function spellOut(text: string): string {
    return fold(text.toLowerCase().replace(/[äöü]/g, (c) => UMLAUTS[c]));
}

/** The words of a query, folded. */
export function queryWords(query: string): string[] {
    return fold(query).split(/\s+/).filter(Boolean);
}

export function matches(text: string, query: string): boolean {
    const words = queryWords(query);
    if (words.length === 0) return true;

    const folded = fold(text);
    const spelledOut = spellOut(text);

    // The spelled-out form only counts for words with «ae», «oe» or «ue»:
    // otherwise «e» would find every «ü».
    return words.every(
        (word) =>
            folded.includes(word) ||
            (/[aou]e/.test(word) && spelledOut.includes(word)),
    );
}

/**
 * Options from an object such as { id: name }, sorted by label. Objects with
 * numeric keys come sorted by key, whatever order the server sent.
 */
export function sortedOptions(
    options: Record<string, string>,
): SearchableOption[] {
    return Object.entries(options)
        .map(([value, label]) => ({ value, label }))
        .sort((a, b) => a.label.localeCompare(b.label, 'de-CH'));
}

/** The label of a value, or the value itself. */
export function labelOf(options: SearchableOption[], value: string): string {
    return options.find((o) => o.value === value)?.label ?? value;
}
