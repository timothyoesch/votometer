// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import AffairLookup from './AffairLookup.vue';
import LoadingState from './LoadingState.vue';

const get = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { errors: {} } }),
    router: { get: (...args: unknown[]) => get(...args) },
}));

describe('public pages (D-109)', () => {
    it('looks up a Geschäft by its number', async () => {
        const page = mount(AffairLookup, { global: { plugins: [i18n] } });
        await page.find('input').setValue(' 21.426 ');
        await page.find('form').trigger('submit');

        expect(get).toHaveBeenCalledWith('/geschaeft?nummer=21.426');
    });

    it('says what happens while loading', () => {
        const states = ['loading', 'throttled', 'failed', 'missing'] as const;
        for (const state of states) {
            const page = mount(LoadingState, {
                props: { state },
                global: { plugins: [i18n] },
            });
            expect(page.text()).not.toBe('');
            expect(page.text()).not.toContain('public.states');
        }
    });
});
