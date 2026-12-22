// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import type { VoteItem } from '@/types';
import VoteBadges from './VoteBadges.vue';

const badges = (
    vote: Pick<VoteItem, 'type' | 'typeLabel' | 'status' | 'statusLabel'> &
        Partial<Pick<VoteItem, 'committee'>>,
    always = false,
) => mount(VoteBadges, { props: { vote, always } });

describe('the badges of an Entscheid', () => {
    it('stay quiet for a planned Abstimmung', () => {
        const page = badges({
            type: 'abstimmung',
            typeLabel: 'Abstimmung',
            status: 'geplant',
            statusLabel: 'Geplant',
        });
        expect(page.find('[data-test="vote-type"]').exists()).toBe(false);
        expect(page.find('[data-test="vote-status"]').exists()).toBe(false);
    });

    it('show «Geplant» when asked to', () => {
        const page = badges(
            {
                type: 'abstimmung',
                typeLabel: 'Abstimmung',
                status: 'geplant',
                statusLabel: 'Geplant',
            },
            true,
        );
        expect(page.find('[data-test="vote-status"]').text()).toBe('Geplant');
    });

    it('name an Antrag and its status', () => {
        const page = badges({
            type: 'antrag',
            typeLabel: 'Antrag',
            status: 'zurueckgezogen',
            statusLabel: 'Zurückgezogen',
        });
        expect(page.find('[data-test="vote-type"]').text()).toBe('Antrag');
        expect(page.find('[data-test="vote-status"]').text()).toBe(
            'Zurückgezogen',
        );
    });
});

describe('a Kommissions-Entscheid (D-103)', () => {
    const vote = {
        type: 'abstimmung' as const,
        typeLabel: 'Abstimmung',
        status: 'geplant' as const,
        statusLabel: 'Geplant',
    };

    it('names the Kommission and who sees it', () => {
        const page = badges({
            ...vote,
            committee: {
                id: 1,
                abbreviation: 'SPK-N',
                name: 'Staatspolitische Kommission NR',
                circles: ['Staatspolitik', 'Demokratie'],
            },
        });
        expect(page.find('[data-test="vote-committee"]').text()).toBe('SPK-N');
        expect(page.find('[data-test="committee-lock"]').text()).toBe(
            'Sichtbar für Kreis Staatspolitik, Demokratie',
        );
    });

    it('says so when no Kreis sees it', () => {
        const page = badges({
            ...vote,
            committee: { id: 1, abbreviation: 'SPK-N', name: '', circles: [] },
        });
        expect(page.find('[data-test="committee-lock"]').text()).toContain(
            'Für niemanden sichtbar',
        );
    });

    it('shows nothing for a council Entscheid', () => {
        expect(
            badges({ ...vote, committee: null })
                .find('[data-test="committee-lock"]')
                .exists(),
        ).toBe(false);
    });
});
