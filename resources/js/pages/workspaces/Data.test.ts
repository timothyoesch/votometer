// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import Data from './Data.vue';

vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    setLayoutProps: () => undefined,
    usePage: () => ({
        props: {
            currentWorkspace: { slug: 'ws', name: 'Team Anna' },
            errors: {},
        },
    }),
}));

const open = () =>
    mount(Data, {
        props: {
            exports: [
                {
                    id: 'e1',
                    status: 'ready',
                    requestedBy: 'Anna',
                    createdAt: '2026-12-20T10:00:00+01:00',
                    expiresAt: '2026-12-21T10:00:00+01:00',
                    size: 2 * 1024 * 1024,
                },
            ],
            deletionDays: 7,
        },
        global: { plugins: [i18n] },
    });

describe('the data page', () => {
    it('says that Kommission content stays out of the export', () => {
        const page = open();
        expect(page.find('[data-test="export-committee"]').text()).toMatch(
            /Kommission/,
        );
        expect(page.find('[data-test="export-item"]').text()).toContain(
            '2.0 MB',
        );
    });

    it('deletes only once the name is typed and a code is given', async () => {
        const page = open();
        const submit = () =>
            page.find<HTMLButtonElement>('[data-test="confirm-delete"]').element
                .disabled;
        expect(submit()).toBe(true);
        await page.find('#delete-name').setValue('Team Ann');
        await page.find('#delete-code').setValue('123456');
        expect(submit()).toBe(true);
        await page.find('#delete-name').setValue('Team Anna');
        expect(submit()).toBe(false);
        expect(page.text()).toContain('7');
    });
});
