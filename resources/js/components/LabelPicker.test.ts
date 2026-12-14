// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import LabelPicker from './LabelPicker.vue';

const put = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    router: { put: (...args: unknown[]) => put(...args) },
}));

const labels = [
    { id: 'l1', name: 'Kernanliegen', color: '#2563EB' },
    { id: 'l2', name: 'Allianz', color: '#16A34A' },
];

const openPicker = async (canCreate = true) => {
    const wrapper = mount(LabelPicker, {
        props: {
            workspace: 'ws',
            affairId: 'a1',
            labels,
            selected: [labels[0]],
            canCreate,
        },
        global: { plugins: [i18n], stubs: { Link: true } },
        attachTo: document.body,
    });
    await wrapper.find('[data-test="label-picker"]').trigger('click');
    await flushPromises();

    return wrapper;
};

const search = async (value: string) => {
    const input = document.querySelector<HTMLInputElement>(
        '[data-test="label-picker-search"]',
    )!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
    await flushPromises();
};

describe('LabelPicker (D-063)', () => {
    beforeEach(() => {
        put.mockReset();
        document.body.innerHTML = '';
    });

    it('toggles a label and saves at once', async () => {
        await openPicker();

        document
            .querySelector<HTMLButtonElement>(
                '[data-test="label-option-Allianz"]',
            )!
            .click();

        expect(put).toHaveBeenCalledOnce();
        expect(put.mock.calls[0][1]).toEqual({
            labels: ['l1', 'l2'],
            create: null,
        });
    });

    it('filters and offers to create an unknown name', async () => {
        await openPicker();
        await search('Klima');

        expect(
            document.querySelector('[data-test="label-option-Kernanliegen"]'),
        ).toBeNull();
        const create = document.querySelector<HTMLButtonElement>(
            '[data-test="label-picker-create"]',
        )!;
        expect(create.textContent).toContain('Label «Klima» erstellen');

        create.click();
        expect(put.mock.calls[0][1]).toEqual({
            labels: ['l1'],
            create: 'Klima',
        });
    });

    it('does not offer to create an existing name or without permission', async () => {
        await openPicker();
        await search('allianz');
        expect(
            document.querySelector('[data-test="label-picker-create"]'),
        ).toBeNull();

        document.body.innerHTML = '';
        await openPicker(false);
        await search('Klima');
        expect(
            document.querySelector('[data-test="label-picker-create"]'),
        ).toBeNull();
    });
});
