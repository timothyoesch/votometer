// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { i18n } from '@/i18n';
import type { ResultRow } from '@/types';
import ResultView from './ResultView.vue';

const row = (
    personId: number,
    name: string,
    match: ResultRow['match'],
): ResultRow => ({
    personId,
    name,
    canton: 'ZH',
    parlGroup: { abbreviation: 'GL', color: '#0f0' },
    stance: 'yes',
    decision: match === 'surprise' ? 'no' : 'yes',
    match,
});

const view = () =>
    mount(ResultView, {
        props: {
            rows: [
                row(1, 'Amstad Eva', 'hit'),
                row(2, 'Zbinden Urs', 'surprise'),
                row(3, 'Meier Ida', 'hit'),
            ],
            ourPosition: 'yes',
        },
        global: { plugins: [i18n] },
    });
const names = (wrapper: ReturnType<typeof view>) =>
    wrapper
        .findAll('tbody tr')
        .map((tr) => tr.text().match(/Amstad|Zbinden|Meier/)?.[0]);

describe('ResultView', () => {
    it('lists surprises first, then by name', () => {
        expect(names(view())).toEqual(['Zbinden', 'Amstad', 'Meier']);
    });

    it('filters by match and offers only matches that occur', async () => {
        const wrapper = view();
        expect(wrapper.find('[data-test=result-filter-open]').exists()).toBe(
            false,
        );
        await wrapper.find('[data-test=result-filter-hit]').trigger('click');
        expect(names(wrapper)).toEqual(['Amstad', 'Meier']);
    });
});
