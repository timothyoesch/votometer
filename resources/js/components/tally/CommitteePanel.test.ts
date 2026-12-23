// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import type {
    CommitteeResult,
    CommitteeRoster,
    Member,
    VoteItem,
} from '@/types';
import CommitteePanel from './CommitteePanel.vue';

const put = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    router: {
        put: (...args: unknown[]) => put(...args),
        post: vi.fn(),
        delete: vi.fn(),
    },
}));

const member = (id: number, name: string): Member =>
    ({ id, name, isPresident: false }) as Member;

const roster = (extra: Partial<CommitteeRoster> = {}): CommitteeRoster => ({
    size: 5,
    presidingId: 1,
    chosenPresidingId: null,
    substitutions: [
        {
            id: 's1',
            person: { id: 4, name: 'Muster Hans' },
            substitute: { id: 9, name: 'Beispiel Eva' },
        },
    ],
    allowsSubstitutes: true,
    canManage: true,
    options: { presiding: [], absent: [], substitutes: [] },
    ...extra,
});

const open = (
    props: {
        roster?: CommitteeRoster;
        result?: CommitteeResult | null;
        canEnterResult?: boolean;
    } = {},
) =>
    mount(CommitteePanel, {
        props: {
            params: { workspace: 'ws', affair: 'a1', vote: 'v1' },
            vote: {
                committee: {
                    id: 5,
                    abbreviation: 'WBK-N',
                    name: 'Kommission für Wissenschaft, Bildung und Kultur NR',
                    circles: ['Bildung'],
                },
            } as VoteItem,
            roster: props.roster ?? roster(),
            members: [member(1, 'Präsidentin Anna'), member(9, 'Beispiel Eva')],
            result: props.result ?? null,
            canEnterResult: props.canEnterResult ?? true,
        },
        global: { plugins: [i18n] },
    });

describe('the Kommission panel (D-106)', () => {
    it('names who presides and who stands in for whom', () => {
        const page = open();
        expect(page.find('[data-test="presiding"]').text()).toContain(
            'Präsidentin Anna',
        );
        expect(page.find('[data-test="substitutions"]').text()).toContain(
            'Muster Hans wird vertreten durch Beispiel Eva',
        );
        expect(page.find('[data-test="substitution-form"]').exists()).toBe(
            true,
        );
    });

    it('offers no substitutes in the GPK', () => {
        const page = open({
            roster: roster({ allowsSubstitutes: false, substitutions: [] }),
        });
        expect(page.find('[data-test="no-substitutes"]').exists()).toBe(true);
        expect(page.find('[data-test="substitution-form"]').exists()).toBe(
            false,
        );
    });

    it('asks for the outcome only on a tie and sends the totals', async () => {
        const page = open();
        await page
            .find('[data-test="enter-committee-result"]')
            .trigger('click');
        await page.find('#c-yes').setValue('3');
        await page.find('#c-no').setValue('2');
        expect(page.find('[data-test="committee-outcome"]').exists()).toBe(
            false,
        );

        await page.find('#c-no').setValue('3');
        expect(page.find('[data-test="committee-outcome"]').exists()).toBe(
            true,
        );
        await page.find('input[value="rejected"]').setValue(true);
        await page
            .find('[data-test="committee-result-form"]')
            .trigger('submit');

        expect(put).toHaveBeenCalledWith(
            expect.stringContaining('committee-result'),
            { yes: 3, no: 3, abstain: 0, outcome: 'rejected' },
            expect.anything(),
        );
    });

    it('shows the totals against the expectation', () => {
        const page = open({
            result: {
                yes: 12,
                no: 12,
                abstain: 1,
                outcome: 'accepted',
                forUs: true,
                expected: { yes: 11, no: 13, result: 'rejected' },
            },
        });
        expect(page.find('[data-test="committee-result-totals"]').text()).toBe(
            '12 Ja : 12 Nein, 1 Enthaltungen → angenommen',
        );
        expect(page.find('[data-test="committee-expected"]').text()).toContain(
            '11 Ja : 13 Nein → abgelehnt',
        );
    });
});
