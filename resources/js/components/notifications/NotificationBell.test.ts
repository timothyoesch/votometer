// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import NotificationBell from './NotificationBell.vue';

vi.mock('@laravel/echo-vue', () => ({ useEchoNotification: vi.fn() }));
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { name: 'Votometer' } }),
    router: { visit: vi.fn() },
}));

const bell = (unread: number) =>
    mount(NotificationBell, {
        props: { userId: 1, unread },
        global: { plugins: [i18n] },
    });

describe('the bell (D-107)', () => {
    it('shows how many are unread', () => {
        expect(bell(3).find('[data-test="bell-unread"]').text()).toBe('3');
        expect(bell(120).find('[data-test="bell-unread"]').text()).toBe('99+');
    });

    it('shows no badge when all are read', () => {
        expect(bell(0).find('[data-test="bell-unread"]').exists()).toBe(false);
    });

    it("listens on the user's own channel", async () => {
        const { useEchoNotification } = await import('@laravel/echo-vue');
        bell(0);
        expect(useEchoNotification).toHaveBeenCalledWith(
            'App.Models.User.1',
            expect.any(Function),
        );
    });
});
