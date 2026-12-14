// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { i18n } from '@/i18n';
import LabelColorPicker from './LabelColorPicker.vue';

const palette = ['#DC2626', '#2563EB', '#16A34A'];

const openPicker = async (modelValue: string) => {
    const wrapper = mount(LabelColorPicker, {
        props: { modelValue, palette },
        global: { plugins: [i18n] },
        attachTo: document.body,
    });
    await wrapper.find('[data-test="label-color"]').trigger('click');
    await flushPromises();

    return wrapper;
};
const find = (test: string) =>
    document.querySelector<HTMLElement>(`[data-test="${test}"]`);

describe('LabelColorPicker', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('offers the palette, with the custom colour hidden until asked for', async () => {
        const wrapper = await openPicker('#2563EB');

        expect(find('swatch-2563EB')?.getAttribute('aria-checked')).toBe(
            'true',
        );
        expect(find('swatch-2563EB')?.getAttribute('aria-label')).toBe('Blau');
        expect(find('custom-hex')).toBeNull();

        find('swatch-16A34A')!.click();
        expect(wrapper.emitted('update:modelValue')).toEqual([['#16A34A']]);
    });

    it('shows the custom field on request and accepts a hex value', async () => {
        const wrapper = await openPicker('#2563EB');
        find('custom-color')!.click();
        await flushPromises();

        const input = find('custom-hex') as HTMLInputElement;
        input.value = '1f6f5c';
        input.dispatchEvent(new Event('input'));
        input.dispatchEvent(new Event('change'));
        await flushPromises();

        expect(wrapper.emitted('update:modelValue')).toEqual([['#1F6F5C']]);
    });

    it('ignores an invalid hex value', async () => {
        const wrapper = await openPicker('#2563EB');
        find('custom-color')!.click();
        await flushPromises();

        const input = find('custom-hex') as HTMLInputElement;
        input.value = '#12';
        input.dispatchEvent(new Event('input'));
        input.dispatchEvent(new Event('change'));
        await flushPromises();

        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    });

    it('opens the custom field straight away for a colour outside the palette', async () => {
        await openPicker('#1F6F5C');

        expect(find('custom-hex')).not.toBeNull();
    });
});
