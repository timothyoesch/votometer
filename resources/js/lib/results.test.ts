// @vitest-environment happy-dom
import { describe, expect, it } from 'vite-plus/test';
import { HttpError } from './http';
import decisions from '../../../tests/Fixtures/tally/decisions.json';
import type { OfficialDecision } from '@/types';
import { decisionStance, pastedReference, sourceError } from './results';

const clipboard = (plain: string, html = '') =>
    ({
        getData: (type: string) => (type === 'text/html' ? html : plain),
    }) as DataTransfer;

describe('pastedReference (D-083)', () => {
    it('keeps numbers on different lines apart', () => {
        expect(pastedReference(clipboard('25.059/31147\r\n5\n'))).toBe(
            '25.059/31147 5',
        );
    });

    it('takes the address when only the link carries the number', () => {
        const url =
            'https://www.parlament.ch/poly/Abstimmung/52/out/vote_52_31147.pdf';
        expect(
            pastedReference(
                clipboard('Protokoll', `<a href="${url}">Protokoll</a>`),
            ),
        ).toBe(url);
        expect(
            pastedReference(
                clipboard('25.059/31147', `<a href="${url}">x</a>`),
            ),
        ).toBe('25.059/31147');
    });

    it('keeps text without any number or link', () => {
        expect(pastedReference(clipboard(' kein\nVerweis '))).toBe(
            'kein Verweis',
        );
    });
});

describe('sourceError', () => {
    it('shows only messages written for people', () => {
        expect(
            sourceError(
                new HttpError(422, { message: 'Mehrere', reason: 'several' }),
            ),
        ).toBe('Mehrere');
        expect(
            sourceError(new HttpError(500, { message: 'Server Error' })),
        ).toContain('nicht erreichbar');
        expect(
            sourceError(new HttpError(429, { message: 'Too Many Attempts.' })),
        ).toContain('Warten Sie eine Minute');
        expect(sourceError(new TypeError('Failed to fetch'))).toContain(
            'nicht erreichbar',
        );
    });
});

// The same table runs in Pest against OfficialDecision::stance() (D-097).
describe('decisionStance', () => {
    it('maps every official decision as the server does', () => {
        const { _comment, ...table } = decisions as Record<string, string>;
        expect(_comment).toBeTruthy();
        for (const [decision, stance] of Object.entries(table)) {
            expect(decisionStance(decision as OfficialDecision), decision).toBe(
                stance,
            );
        }
    });
});
