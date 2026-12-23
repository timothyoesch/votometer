// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import NotificationPreferencesForm from './NotificationPreferencesForm.vue';

const put = vi.fn();
const post = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    router: {
        put: (...args: unknown[]) => put(...args),
        post: (...args: unknown[]) => post(...args),
    },
}));

const workspaces = [
    {
        id: 'w1',
        name: 'Team Anna',
        preferences: {
            mentions: true,
            replies: true,
            digest_changes: false,
            digest_people: false,
            digest_followed: false,
            digest_tasks: false,
        },
    },
];

describe('notification preferences (D-107)', () => {
    it('saves a workspace as soon as a box changes', async () => {
        const page = mount(NotificationPreferencesForm, {
            props: {
                workspaces,
                url: '/settings/notifications',
                method: 'put',
            },
            global: { plugins: [i18n] },
        });

        await page.find('[data-test="digest_people-w1"]').setValue(true);

        expect(put).toHaveBeenCalledWith(
            '/settings/notifications',
            {
                workspace_id: 'w1',
                mentions: true,
                replies: true,
                digest_changes: false,
                digest_people: true,
                digest_followed: false,
                digest_tasks: false,
            },
            expect.anything(),
        );
    });

    it('posts to the signed link from an e-mail', async () => {
        const page = mount(NotificationPreferencesForm, {
            props: {
                workspaces,
                url: '/benachrichtigungen/1?signature=x',
                method: 'post',
            },
            global: { plugins: [i18n] },
        });

        await page.find('[data-test="mentions-w1"]').setValue(false);

        expect(post).toHaveBeenCalledWith(
            '/benachrichtigungen/1?signature=x',
            expect.objectContaining({ workspace_id: 'w1', mentions: false }),
            expect.anything(),
        );
    });

    it('says so without workspaces', () => {
        const page = mount(NotificationPreferencesForm, {
            props: { workspaces: [], url: '/x', method: 'put' },
            global: { plugins: [i18n] },
        });
        expect(page.text()).toContain('noch keinem Arbeitsbereich');
    });
});
