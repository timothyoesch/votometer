// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import Search from './Search.vue';

const get = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    usePage: () => ({ props: { errors: {} } }),
    router: { get: (...args: unknown[]) => get(...args) },
}));

const open = () =>
    mount(Search, {
        global: { plugins: [i18n], directives: { focus: {} } },
    });

describe('the search page (D-109)', () => {
    it('looks up the number typed in', async () => {
        const page = open();
        await page.find('#search-number').setValue(' 21.426 ');
        await page.find('[data-test="search-form"]').trigger('submit');

        expect(get).toHaveBeenLastCalledWith(
            '/geschaeft?nummer=21.426',
            {},
            expect.anything(),
        );
    });

    it('offers examples and the members', async () => {
        const page = open();
        await page.findAll('button[type="button"]')[1].trigger('click');

        expect(get).toHaveBeenLastCalledWith(
            '/geschaeft?nummer=23.041',
            {},
            expect.anything(),
        );
        expect(page.find('[data-test="search-people"]').text()).toBe(
            'Alle Ratsmitglieder',
        );
        expect(page.find('[data-test="search-cta"]').exists()).toBe(true);
    });
});
