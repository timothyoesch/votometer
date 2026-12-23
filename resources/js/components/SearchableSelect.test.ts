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
import { nextTick } from 'vue';
import { i18n } from '@/i18n';
import SearchableSelect from './SearchableSelect.vue';

const getJson = vi.fn();
vi.mock('@/lib/http', () => ({
    getJson: (...args: unknown[]) => getJson(...args),
}));

const cantons = { '': 'Alle', ZH: 'Zürich', BE: 'Bern', GE: 'Genève' };

const mountSelect = (props: Record<string, unknown> = {}) =>
    mount(SearchableSelect, {
        props: { options: cantons, modelValue: '', ...props },
        global: { plugins: [i18n] },
        attachTo: document.body,
    });

const trigger = () =>
    document.querySelector<HTMLButtonElement>('button[role="combobox"]')!;
const input = () =>
    document.querySelector<HTMLInputElement>(
        '[data-slot="searchable-select-search"]',
    )!;
const shown = () =>
    [
        ...document.querySelectorAll<HTMLElement>(
            '[data-slot="searchable-select-option"]',
        ),
    ].map((el) => el.textContent?.trim());

const openSelect = async () => {
    trigger().click();
    await flushPromises();
    await nextTick();
};

const type = async (value: string) => {
    input().value = value;
    input().dispatchEvent(new Event('input'));
    await flushPromises();
};

const key = async (el: HTMLElement, name: string) => {
    el.dispatchEvent(
        new KeyboardEvent('keydown', { key: name, bubbles: true }),
    );
    await flushPromises();
};

describe('SearchableSelect (D-091)', () => {
    beforeEach(() => {
        getJson.mockReset();
        document.body.innerHTML = '';
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('shows the chosen label, and the empty choice when nothing is chosen', async () => {
        const wrapper = mountSelect({ modelValue: 'BE' });
        expect(trigger().textContent).toContain('Bern');
        // The label may be cut off; the title shows all of it.
        expect(trigger().title).toBe('Bern');

        await wrapper.setProps({ modelValue: '' });
        expect(trigger().textContent).toContain('Alle');
    });

    it('lists the empty choice first, whatever the order of the keys', async () => {
        mountSelect({ options: { 12: 'Zwölf', 3: 'Drei', '': 'Alle' } });
        await openSelect();

        expect(shown()).toEqual(['Alle', 'Drei', 'Zwölf']);
    });

    it('keeps the order of an array and shows groups', async () => {
        mountSelect({
            options: [
                { value: '', label: 'Keine Angabe' },
                { value: '2', label: 'Zora', group: 'Nationalrat' },
                { value: '1', label: 'Anna', group: 'Nationalrat' },
                { value: '3', label: 'Bea', group: 'Ständerat' },
            ],
        });
        await openSelect();

        expect(shown()).toEqual(['Keine Angabe', 'Zora', 'Anna', 'Bea']);
        const labels = [
            ...document.querySelectorAll(
                '[data-slot="searchable-select-group"]',
            ),
        ].map((el) => el.textContent?.trim());
        expect(labels).toContain('Nationalrat');
        expect(labels).toContain('Ständerat');
    });

    it('lists each value once', async () => {
        mountSelect({
            options: [
                { value: '', label: 'Alle' },
                { value: '7', label: 'SP' },
                { value: '7', label: 'SP' },
                { value: '3', label: 'GL' },
                { value: '7', label: 'SP' },
            ],
        });
        await openSelect();

        expect(shown()).toEqual(['Alle', 'SP', 'GL']);
    });

    it.each([
        ['zurich', ['Zürich']],
        ['ZÜRICH', ['Zürich']],
        ['zuerich', ['Zürich']],
        ['gen', ['Genève']],
        ['e', ['Alle', 'Bern', 'Genève']],
    ])(
        'filters «%s» without regard to case and accents',
        async (query, expected) => {
            mountSelect();
            await openSelect();
            await type(query);

            expect(shown()).toEqual(expected);
        },
    );

    it('finds an option by its description and shows it', async () => {
        mountSelect({
            options: [
                {
                    value: '7',
                    label: 'WBK-N',
                    description:
                        'Kommission für Wissenschaft, Bildung und Kultur',
                },
                { value: '8', label: 'UREK-N' },
            ],
        });
        await openSelect();
        await type('bildung');

        expect(shown()).toHaveLength(1);
        expect(shown()[0]).toContain('WBK-N');
        expect(shown()[0]).toContain('Bildung');
    });

    it('closes with Escape without changing the value', async () => {
        const wrapper = mountSelect({ modelValue: 'ZH' });
        await openSelect();
        await key(input(), 'Escape');
        await nextTick();

        expect(trigger().getAttribute('aria-expanded')).toBe('false');
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    });

    it('says when nothing matches', async () => {
        mountSelect();
        await openSelect();
        await type('Basel');

        expect(shown()).toEqual([]);
        expect(document.body.textContent).toContain('Keine Treffer');
    });

    it('chooses with the keyboard', async () => {
        const wrapper = mountSelect();
        await openSelect();
        await type('gen');
        await key(input(), 'ArrowDown');
        await key(input(), 'Enter');

        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['GE']);
    });

    it('clears with the empty choice', async () => {
        const wrapper = mountSelect({ modelValue: 'ZH' });
        await openSelect();

        document
            .querySelector<HTMLElement>(
                '[data-slot="searchable-select-option"][data-value=""]',
            )!
            .click();
        await flushPromises();

        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['']);
    });

    it('opens and searches when someone types on the closed field', async () => {
        mountSelect();
        await key(trigger(), 'b');
        await nextTick();
        await flushPromises();

        expect(input().value).toBe('b');
        expect(shown()).toEqual(['Bern']);
    });

    it('does nothing while disabled', async () => {
        mountSelect({ disabled: true });
        await openSelect();

        expect(input()).toBeNull();
    });

    it('asks the server once someone types, and keeps the chosen label', async () => {
        vi.useFakeTimers();
        getJson.mockResolvedValue({
            options: [{ value: 'a9', label: '19.050 Älteres Geschäft' }],
        });
        const wrapper = mountSelect({
            options: { '': 'Allgemein', a1: '25.059 Neues Geschäft' },
            searchUrl: (q: string) => `/search?q=${encodeURIComponent(q)}`,
        });
        await openSelect();
        expect(shown()).toEqual(['Allgemein', '25.059 Neues Geschäft']);

        await type('alter');
        // Before the server answers, the given options are filtered here.
        expect(document.body.textContent).toContain('Wird gesucht');
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();

        expect(getJson).toHaveBeenCalledOnce();
        expect(getJson).toHaveBeenCalledWith('/search?q=alter');
        expect(shown()).toEqual(['19.050 Älteres Geschäft']);

        document
            .querySelector<HTMLElement>(
                '[data-slot="searchable-select-option"][data-value="a9"]',
            )!
            .click();
        await flushPromises();
        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['a9']);

        await wrapper.setProps({ modelValue: 'a9' });
        expect(trigger().textContent).toContain('19.050 Älteres Geschäft');
    });

    it('says when the server search failed', async () => {
        vi.useFakeTimers();
        getJson.mockRejectedValue(new Error('offline'));
        mountSelect({ searchUrl: () => '/search' });
        await openSelect();
        await type('x');
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();

        expect(document.body.textContent).toContain(
            'Die Suche hat nicht geklappt',
        );
    });
});
