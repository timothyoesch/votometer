// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { i18n } from '@/i18n';
import type { OfficialDecision, ResultMember } from '@/types';
import ResultViews from './ResultViews.vue';

const WAK = 10;
const SGK = 6;

const member = (
    id: number,
    lastName: string,
    decision: OfficialDecision,
    extra: Partial<ResultMember> = {},
): ResultMember => ({
    id,
    name: `Eva ${lastName}`,
    firstName: 'Eva',
    lastName,
    canton: 'ZH',
    parlGroup: {
        id: 1,
        abbreviation: 'GL',
        name: 'Grünliberale',
        color: '#0f0',
    },
    party: 'GLP',
    gender: 'f',
    language: 'de',
    seat: id,
    isPresident: false,
    portrait: null,
    portraitSource: null,
    committees: [WAK],
    decision,
    ...extra,
});

const view = () =>
    mount(ResultViews, {
        props: {
            members: [
                member(1, 'Amstad', 'yes'),
                member(2, 'Zbinden', 'no', {
                    canton: 'BE',
                    committees: [WAK, SGK],
                }),
                member(3, 'Meier', 'excused', { committees: [] }),
                member(4, 'Rossi', 'president', {
                    isPresident: true,
                    parlGroup: null,
                    canton: 'TI',
                }),
            ],
            committees: [
                {
                    id: SGK,
                    name: 'SGK-N',
                    title: 'Kommission für soziale Sicherheit',
                },
                { id: WAK, name: 'WAK-N', title: 'Kommission für Wirtschaft' },
            ],
            seatMap: {
                viewBox: [0, 0, 100, 100],
                seats: [1, 2, 3, 4, 5].map((seat) => ({
                    seat,
                    canton: 'ZH',
                    x: seat * 20,
                    y: 10,
                    rotation: 0,
                })),
            },
        },
        global: { plugins: [i18n] },
    });
const show = async (wrapper: ReturnType<typeof view>, v: string) =>
    wrapper.find(`[data-test=result-view-${v}]`).trigger('click');
const columns = (wrapper: ReturnType<typeof view>) =>
    wrapper.findAll('[data-group]').map((g) => ({
        key: g.attributes('data-group'),
        members: g.findAll('[data-member]').map((m) => m.text()),
    }));

describe('ResultViews (D-097)', () => {
    beforeEach(() => localStorage.clear());

    it('lists everyone with the official decision', () => {
        const items = view().findAll('[data-test=decisions] li');
        expect(items.map((li) => li.text())).toEqual([
            expect.stringMatching(/^Amstad Eva.*Ja$/),
            expect.stringMatching(/^Meier Eva.*Entschuldigt$/),
            expect.stringMatching(/^Rossi Eva.*Präsidium$/),
            expect.stringMatching(/^Zbinden Eva.*Nein$/),
        ]);
    });

    it('groups by Fraktion with Ja and Nein counts', async () => {
        const wrapper = view();
        await show(wrapper, 'groups');
        expect(columns(wrapper).map((c) => c.key)).toEqual(['GL', '–']);
        expect(
            wrapper.find('[data-group=GL] [data-test=plain-summary]').text(),
        ).toContain('1 Ja');
        expect(
            wrapper
                .find('[data-group=GL] [data-member="3"]')
                .attributes('title'),
        ).toContain('Entschuldigt');
    });

    it('groups by Kommission, with members in several, and the rest last', async () => {
        const wrapper = view();
        await show(wrapper, 'committees');
        expect(columns(wrapper)).toEqual([
            { key: String(SGK), members: ['Zbinden'] },
            {
                key: String(WAK),
                members: [
                    'Amstad',
                    expect.stringContaining('Rossi'),
                    'Zbinden',
                ],
            },
            { key: 'none', members: ['Meier'] },
        ]);
    });

    it('groups by Kanton', async () => {
        const wrapper = view();
        await show(wrapper, 'cantons');
        expect(columns(wrapper).map((c) => c.key)).toEqual(['BE', 'TI', 'ZH']);
    });

    it('fills the seating chart and dims who the search leaves out', async () => {
        const wrapper = view();
        await show(wrapper, 'hemicycle');
        expect(wrapper.findAll('[data-seat]')).toHaveLength(4);
        expect(wrapper.find('[data-vacant="5"]').exists()).toBe(true);
        expect(wrapper.find('[data-seat="2"] title').text()).toContain('Nein');

        await wrapper.find('input[type=search]').setValue('Zbinden');
        expect(wrapper.find('[data-seat="1"]').attributes('opacity')).toBe(
            '0.2',
        );
        expect(wrapper.find('[data-seat="2"]').attributes('opacity')).toBe('1');
    });

    it('remembers the view and asks the page to open a member', async () => {
        const wrapper = view();
        await show(wrapper, 'cantons');
        expect(localStorage.getItem('votometer.resultView')).toBe('cantons');

        await wrapper.find('[data-member="1"]').trigger('click');
        expect(wrapper.emitted('open')).toEqual([[1]]);
    });
});
