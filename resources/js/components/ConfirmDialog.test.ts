// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { defineComponent, ref } from 'vue';
import { i18n } from '@/i18n';
import ConfirmDialog from './ConfirmDialog.vue';

const confirmButton = () =>
    document.querySelector<HTMLButtonElement>('[data-test="confirm"]');

describe('ConfirmDialog', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('closes once confirmed, after the handler has run (v-model)', async () => {
        const seen: boolean[] = [];
        const Host = defineComponent({
            components: { ConfirmDialog },
            setup: () => {
                const open = ref(true);
                return { open, onConfirm: () => seen.push(open.value) };
            },
            template: `<ConfirmDialog v-model:open="open" title="Löschen?" confirm-label="Löschen" @confirm="onConfirm" />`,
        });
        const host = mount(Host, {
            global: { plugins: [i18n] },
            attachTo: document.body,
        });
        await flushPromises();

        confirmButton()!.click();
        await flushPromises();

        expect(seen).toEqual([true]);
        expect((host.vm as unknown as { open: boolean }).open).toBe(false);
        expect(confirmButton()).toBeNull();
    });

    it('closes when open follows a value that is reset on close', async () => {
        const removed: string[] = [];
        const Host = defineComponent({
            components: { ConfirmDialog },
            setup: () => {
                const item = ref<string | null>('Resultat');
                return {
                    item,
                    remove: () => item.value && removed.push(item.value),
                };
            },
            template: `<ConfirmDialog :open="item !== null" title="Löschen?" confirm-label="Löschen" @update:open="(o) => !o && (item = null)" @confirm="remove" />`,
        });
        const host = mount(Host, {
            global: { plugins: [i18n] },
            attachTo: document.body,
        });
        await flushPromises();

        confirmButton()!.click();
        await flushPromises();

        expect(removed).toEqual(['Resultat']);
        expect((host.vm as unknown as { item: string | null }).item).toBeNull();
    });
});
