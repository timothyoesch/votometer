// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import Index from './Index.vue';

const calls: { method: string; url: string }[] = [];
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { currentWorkspace: { slug: 'ws' } } }),
    router: {
        post: (url: string) => calls.push({ method: 'post', url }),
        delete: (url: string) => calls.push({ method: 'delete', url }),
    },
}));

const item = {
    key: 'affair:a1',
    type: 'affair' as const,
    title: 'Pelzimport',
    context: '21.426',
    deletedAt: '2026-12-20T10:00:00+01:00',
    deletedBy: 'Anna',
    purgeOn: '2027-01-19T10:00:00+01:00',
};

const open = (props: Record<string, unknown>) =>
    mount(Index, {
        props: { items: [item], days: 30, canPurge: false, ...props },
        global: {
            plugins: [i18n],
            stubs: { ConfirmDialog: true },
        },
    });

describe('the trash', () => {
    it('lists what was deleted, by whom and until when', () => {
        const text = open({}).text();
        expect(text).toContain('Pelzimport');
        expect(text).toContain('Anna');
        expect(text).toContain('19.01.2027');
    });

    it('restores, and lets only owners delete for good', async () => {
        const page = open({});
        expect(page.find('[data-test="purge"]').exists()).toBe(false);
        await page.find('[data-test="restore"]').trigger('click');
        expect(calls.at(-1)).toEqual({
            method: 'post',
            url: '/w/ws/papierkorb/affair:a1/wiederherstellen',
        });
        expect(
            open({ canPurge: true }).find('[data-test="purge"]').exists(),
        ).toBe(true);
    });

    it('says when it is empty', () => {
        expect(
            open({ items: [] }).findAll('[data-test="trash-item"]'),
        ).toHaveLength(0);
    });
});
