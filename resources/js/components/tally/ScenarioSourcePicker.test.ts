// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { i18n } from '@/i18n';
import type { ScenarioSourceItem } from '@/types';
import ScenarioSourcePicker from './ScenarioSourcePicker.vue';

const getJson = vi.fn();
vi.mock('@/lib/http', () => ({
    getJson: (...args: unknown[]) => getJson(...args),
}));

const source = (
    id: string,
    over: Partial<ScenarioSourceItem> = {},
): ScenarioSourceItem => ({
    type: 'scenario',
    id,
    name: `Szenario ${id}`,
    isMain: false,
    scope: 'workspace',
    vote: 'Eintreten',
    affair: '25.059 Importverbot',
    date: null,
    reference: null,
    meaningYes: null,
    meaningNo: null,
    swap: false,
    counts: {},
    ...over,
});
const own = source('eigenes', { scope: 'vote' });

const open = () =>
    mount(ScenarioSourcePicker, {
        props: {
            sources: [own],
            more: true,
            searchUrl: (q: string) => `/sources?q=${q}`,
            modelValue: own,
        },
        global: { plugins: [i18n] },
    });
const type = async (picker: ReturnType<typeof open>, q: string) => {
    await picker.find('[data-test="source-search"]').setValue(q);
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();
};

describe('ScenarioSourcePicker (D-084)', () => {
    beforeEach(() => {
        getJson.mockReset();
        vi.useFakeTimers();
    });
    afterEach(() => vi.useRealTimers());

    it('lists results and scenarios alike, and keeps the chosen one', async () => {
        getJson.mockResolvedValue({
            sources: [
                source('r', {
                    type: 'result',
                    name: 'Art. 14b',
                    vote: null,
                    reference: '25.059/31147',
                }),
                source('s'),
            ],
            more: false,
        });
        const picker = open();
        expect(picker.text()).toContain('Es gibt noch mehr');
        await type(picker, 'pelz');

        expect(getJson).toHaveBeenCalledExactlyOnceWith('/sources?q=pelz');
        expect(picker.findAll('input[name="source"]')).toHaveLength(3);
        expect(picker.text()).toContain('25.059/31147 · 25.059 Importverbot');

        await picker.find('input[value="result:r"]').trigger('change');
        expect(picker.emitted('update:modelValue')?.[0]).toMatchObject([
            { id: 'r' },
        ]);
    });

    it('asks once for fast typing and ignores late answers', async () => {
        let answerFirst: (value: unknown) => void = () => undefined;
        getJson
            .mockReturnValueOnce(new Promise((r) => (answerFirst = r)))
            .mockResolvedValueOnce({ sources: [source('neu')], more: false });
        const picker = open();
        await picker.find('[data-test="source-search"]').setValue('a');
        await type(picker, 'ab');
        await type(picker, 'abc');
        answerFirst({ sources: [source('alt')], more: false });
        await flushPromises();

        expect(getJson).toHaveBeenCalledTimes(2);
        expect(picker.text()).toContain('Szenario neu');
        expect(picker.text()).not.toContain('Szenario alt');
    });

    it('says when nothing was found or the search failed', async () => {
        getJson.mockResolvedValueOnce({ sources: [], more: false });
        const picker = open();
        await type(picker, 'xyz');
        expect(picker.find('[role="status"]').text()).toBe('Nichts gefunden.');

        getJson.mockRejectedValueOnce(new Error('offline'));
        await type(picker, 'xyzz');
        expect(picker.find('[role="status"]').text()).toContain(
            'nicht geklappt',
        );
        // Back to the closest ones.
        await type(picker, '');
        expect(picker.find('[role="status"]').text()).toBe('');
    });
});
