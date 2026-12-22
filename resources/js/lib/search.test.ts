import { describe, expect, it } from 'vite-plus/test';
import { fold, matches, queryWords } from './search';

describe('search matching (D-091)', () => {
    it('folds case and accents', () => {
        expect(fold('Zürich')).toBe('zurich');
        expect(fold('Genève')).toBe('geneve');
        expect(fold('NEUCHÂTEL')).toBe('neuchatel');
    });

    it.each([
        ['zurich', 'Zürich'],
        ['Zürich', 'Zurich'],
        ['ZÜR', 'Zürich'],
        ['zuerich', 'Zürich'],
        ['geneve', 'Genève'],
        ['grüne', 'Grüne Fraktion'],
        ['gruene', 'Grüne Fraktion'],
        ['frak gr', 'Grüne Fraktion'],
        ['21.4', '21.426 Parlamentarische Initiative'],
    ])('finds «%s» in «%s»', (query, text) => {
        expect(matches(text, query)).toBe(true);
    });

    it.each([
        ['bern', 'Zürich'],
        ['grüne sp', 'Grüne Fraktion'],
        ['zuerich', 'Zurich'],
        ['e', 'Zürich'],
    ])('does not find «%s» in «%s»', (query, text) => {
        expect(matches(text, query)).toBe(false);
    });

    it('matches everything for an empty query', () => {
        expect(matches('Zürich', '')).toBe(true);
        expect(matches('Zürich', '   ')).toBe(true);
        expect(queryWords('  Zürich  Bern ')).toEqual(['zurich', 'bern']);
    });
});
