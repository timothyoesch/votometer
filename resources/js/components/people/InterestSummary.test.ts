// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import type { InterestSummary as Summary } from '@/types';
import InterestSummary from './InterestSummary.vue';

const getJson = vi.fn();
vi.mock('@/lib/http', () => ({
    getJson: (...args: unknown[]) => getJson(...args),
}));

const summary = (listed = true): Summary => ({
    register: {
        items: [
            {
                organisation: 'Hadia Medical Swiss',
                legalForm: 'Verein',
                role: 'Patronat, Präsident(in)',
                paid: false,
                since: null,
            },
        ],
        total: 7,
        sourceUrl: 'https://www.parlament.ch/de/biografie/name/3891',
    },
    lobbywatch: {
        listed,
        url: listed
            ? 'https://daten.lobbywatch.ch/de/parlamentarier/125'
            : 'https://daten.lobbywatch.ch/de/search?term=X',
        total: listed ? 80 : 0,
        counts: { hoch: 2, mittel: 7, tief: 71 },
        branches: listed
            ? [
                  { name: 'Wirtschaft', count: 12 },
                  { name: 'Bildung', count: 9 },
              ]
            : [],
    },
});

const mountSummary = (personUrl: string | null = '/w/ws/people/1') =>
    mount(InterestSummary, {
        props: { url: '/interests', personId: 1, personUrl },
        global: { plugins: [i18n] },
    });

describe('InterestSummary', () => {
    beforeEach(() => getJson.mockReset());

    it('loads the summary for the member and shortens the register', async () => {
        getJson.mockResolvedValue(summary());
        const wrapper = mountSummary();
        await flushPromises();

        expect(getJson).toHaveBeenCalledWith('/interests?person=1');
        expect(wrapper.get('summary').text()).toContain('(7)');
        const register = wrapper.get('[data-test="interests-register"]');
        expect(register.text()).toContain(
            'Hadia Medical Swiss · Patronat, Präsident(in) · ehrenamtlich',
        );
        expect(register.text()).toContain('und 6 weitere');
        expect(
            wrapper.get('[data-test="interests-lobbywatch"]').text(),
        ).toContain('80 · Wirksamkeit 2 hoch, 7 mittel, 71 tief');
        expect(
            wrapper.get('[data-test="interests-lobbywatch"]').text(),
        ).toContain('Branchen: Wirtschaft (12), Bildung (9)');
        expect(
            wrapper
                .get('[data-test="interests-person-link"]')
                .attributes('href'),
        ).toBe('/w/ws/people/1?tab=interessen');
    });

    it('links to a search for members Lobbywatch does not list, and has no person link for guests', async () => {
        getJson.mockResolvedValue(summary(false));
        const wrapper = mountSummary(null);
        await flushPromises();

        expect(wrapper.text()).toContain(
            'Lobbywatch führt dieses Ratsmitglied noch nicht.',
        );
        expect(
            wrapper.get('[data-test="lobbywatch-link"]').attributes('href'),
        ).toBe('https://daten.lobbywatch.ch/de/search?term=X');
        expect(
            wrapper.find('[data-test="interests-person-link"]').exists(),
        ).toBe(false);
    });

    it('reloads when another member is opened', async () => {
        getJson.mockResolvedValue(summary());
        const wrapper = mountSummary();
        await flushPromises();
        await wrapper.setProps({ personId: 2 });
        await flushPromises();

        expect(getJson).toHaveBeenLastCalledWith('/interests?person=2');
    });
});
