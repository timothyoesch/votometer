// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { i18n } from '@/i18n';
import type { LobbywatchInterest, PersonInterests } from '@/types';
import InterestsPanel from './InterestsPanel.vue';

const lw = (
    organisation: string,
    branch: string,
    extra: Partial<LobbywatchInterest> = {},
): LobbywatchInterest => ({
    organisation,
    legalForm: 'Verein',
    role: 'Vorstand, Präsident*in',
    description: null,
    branch,
    lobbyGroup: 'Krankenkassen',
    effectiveness: 'tief',
    compensation: null,
    since: null,
    ...extra,
});

const interests = (
    lobbywatch: Partial<PersonInterests['lobbywatch']> = {},
): PersonInterests => ({
    register: {
        items: [
            {
                organisation: 'Hadia Medical Swiss',
                legalForm: 'Verein',
                role: 'Patronat, Präsident(in)',
                paid: false,
                since: '2024-06-01',
            },
            {
                organisation: 'PolyReg',
                legalForm: null,
                role: 'Vorstand',
                paid: true,
                since: null,
            },
        ],
        updatedAt: '2026-12-12T03:00:00+01:00',
        sourceUrl: 'https://www.parlament.ch/de/biografie/name/3891',
    },
    lobbywatch: {
        listed: true,
        url: 'https://daten.lobbywatch.ch/de/parlamentarier/125',
        total: 3,
        counts: { hoch: 1, mittel: 0, tief: 2 },
        branches: [
            { name: 'Gesundheit', count: 2 },
            { name: 'Wirtschaft', count: 1 },
        ],
        items: [
            lw('Z-AG', 'Wirtschaft', {
                effectiveness: 'hoch',
                compensation: 'CHF 5’000 pro Jahr',
            }),
            lw('A-Verein', 'Gesundheit'),
            lw('B-Verein', 'Gesundheit'),
        ],
        guests: [
            {
                name: 'Michael, Anna-Lea',
                function: 'Persönliche/r Mitarbeiter/in',
                mandates: [
                    {
                        organisation: 'Universität Zürich',
                        role: 'Tätig',
                        branch: 'Bildung',
                    },
                ],
            },
        ],
        ...lobbywatch,
    },
});

const panel = (data = interests()) =>
    mount(InterestsPanel, {
        props: { interests: data },
        global: { plugins: [i18n] },
    });

describe('InterestsPanel', () => {
    it('lists the register with paid and unpaid ties and its source', () => {
        const register = panel().get('[data-test="register"]');

        expect(register.findAll('li')).toHaveLength(2);
        expect(register.text()).toContain('Hadia Medical Swiss');
        expect(register.text()).toContain('Verein · Patronat, Präsident(in)');
        expect(register.text()).toContain('ehrenamtlich');
        expect(register.text()).toContain('bezahlt');
        expect(register.text()).toContain('Stand 12.12.2026');
        expect(register.find('a').attributes('href')).toBe(
            'https://www.parlament.ch/de/biografie/name/3891',
        );
    });

    it('shows Lobbywatch separately, with counts, licence and profile', () => {
        const section = panel().get('[data-test="lobbywatch"]');

        expect(section.get('[data-test="lobbywatch-counts"]').text()).toContain(
            '1 hoch, 0 mittel, 2 tief',
        );
        expect(section.text()).toContain('Lizenz CC BY-SA 4.0');
        expect(section.text()).toContain('CHF 5’000 pro Jahr');
        expect(section.text()).toContain('Wirtschaft › Krankenkassen');
        expect(
            section.get('[data-test="lobbywatch-link"]').attributes('href'),
        ).toBe('https://daten.lobbywatch.ch/de/parlamentarier/125');
    });

    it('filters Lobbywatch ties by Branche', async () => {
        const wrapper = panel();
        const items = () =>
            wrapper
                .findAll('[data-test="lobbywatch-items"] > li')
                .map((li) => li.find('.font-medium').text());

        expect(items()).toEqual(['Z-AG', 'A-Verein', 'B-Verein']);
        await wrapper.get('[data-test="branch-filter"]').setValue('Gesundheit');
        expect(items()).toEqual(['A-Verein', 'B-Verein']);
    });

    it('labels the badge holders as including former ones', () => {
        const guests = panel().get('[data-test="guests"]');

        expect(guests.text()).toContain('inkl. frühere');
        expect(guests.text()).toContain('Michael, Anna-Lea');
        expect(guests.text()).toContain('Universität Zürich · Tätig · Bildung');
    });

    it('offers a search when Lobbywatch does not list the member', () => {
        const wrapper = panel(
            interests({
                listed: false,
                url: 'https://daten.lobbywatch.ch/de/search?term=Neu',
                total: 0,
                items: [],
                guests: [],
                branches: [],
            }),
        );

        expect(wrapper.text()).toContain(
            'Lobbywatch führt dieses Ratsmitglied noch nicht.',
        );
        expect(
            wrapper.get('[data-test="lobbywatch-link"]').attributes('href'),
        ).toBe('https://daten.lobbywatch.ch/de/search?term=Neu');
        expect(wrapper.find('[data-test="guests"]').exists()).toBe(false);
    });
});
