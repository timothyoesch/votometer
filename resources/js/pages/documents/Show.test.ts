// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import Show from './Show.vue';

type Visit = {
    onError?: (e: Record<string, string>) => void;
    onSuccess?: () => void;
};
/** What the page sent, and how the server answers. */
const calls: { method: string; url: string; data: unknown }[] = [];
let answer: (options: Visit) => void = () => undefined;
let guest: { affairId: string } | null = null;
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { currentWorkspace: { slug: 'ws' }, guest } }),
    router: {
        put: (url: string, data: unknown, options: Visit) => {
            calls.push({ method: 'put', url, data });
            answer(options);
        },
        get: (url: string, data: unknown) =>
            calls.push({ method: 'get', url, data }),
        post: (url: string, data: unknown) =>
            calls.push({ method: 'post', url, data }),
        reload: () => undefined,
    },
}));

const props = (over: Record<string, unknown> = {}) => ({
    affair: { id: 'a1', title: 'Geschäft', shortNumber: '21.426' },
    document: {
        id: 'd1',
        title: 'Argumentarium',
        html: '<h2>Ziel</h2><p>Text</p>',
        json: {
            type: 'doc',
            content: [
                {
                    type: 'paragraph',
                    content: [{ type: 'text', text: 'Text' }],
                },
            ],
        },
        version: 3,
        isBriefing: false,
        updatedAt: '2026-12-24T10:00:00+01:00',
        updatedBy: 'Eva Editor',
    },
    versions: [
        {
            version: 3,
            title: 'Argumentarium',
            author: 'Eva Editor',
            createdAt: null,
            restoredFrom: null,
        },
        {
            version: 2,
            title: 'Argumentarium',
            author: 'Otto Anders',
            createdAt: null,
            restoredFrom: null,
        },
    ],
    viewing: null,
    can: { update: true },
    ...over,
});
const page = (over: Record<string, unknown> = {}) =>
    mount(Show, {
        props: props(over),
        global: { plugins: [i18n] },
        attachTo: document.body,
    });

describe('documents/Show (D-098)', () => {
    beforeEach(() => {
        calls.length = 0;
        answer = () => undefined;
        guest = null;
    });

    it('shows the text, who saved it and the versions', async () => {
        const wrapper = page();
        expect(wrapper.find('[data-test=document-body]').html()).toContain(
            '<h2>Ziel</h2>',
        );
        expect(wrapper.find('[data-test=document-meta]').text()).toContain(
            'Version 3',
        );
        expect(wrapper.find('[data-test=document-meta]').text()).toContain(
            'Eva Editor',
        );

        await wrapper.find('[data-test=toggle-history]').trigger('click');
        await wrapper.find('[data-test=version-2]').trigger('click');
        expect(calls).toEqual([
            {
                method: 'get',
                url: '/w/ws/affairs/a1/documents/d1',
                data: { version: 2 },
            },
        ]);
    });

    it('saves based on the version it started from, and shows a conflict', async () => {
        answer = (options) =>
            options.onError?.({
                version:
                    'Otto Anders hat das Dokument um 10:05 Uhr gespeichert.',
            });
        const wrapper = page();
        await wrapper.find('[data-test=edit-document]').trigger('click');
        await flushPromises();
        await wrapper.find('[data-test=save-document]').trigger('submit');
        await flushPromises();

        expect(calls[0]).toMatchObject({
            method: 'put',
            url: '/w/ws/affairs/a1/documents/d1',
            data: { title: 'Argumentarium', version: 3 },
        });
        expect(wrapper.find('[data-test=conflict]').text()).toContain(
            'Otto Anders',
        );
        // Still writing: nothing is lost.
        expect(wrapper.find('[data-test=document-editor]').exists()).toBe(true);
    });

    it('styles headings in the editor like the saved text', async () => {
        const wrapper = page();
        await wrapper.find('[data-test=edit-document]').trigger('click');
        await flushPromises();

        // Tiptap writes level 1 as h1; .document-editor styles it like the
        // h2 of the saved HTML.
        expect(wrapper.find('[data-test=document-editor]').classes()).toEqual(
            expect.arrayContaining(['prose-document', 'document-editor']),
        );
    });

    it('offers an old version to restore', async () => {
        const wrapper = page({
            viewing: { version: 2, title: 'Alt', html: '<p>Alt</p>' },
        });
        expect(wrapper.find('[data-test=viewing-version]').exists()).toBe(true);
        expect(wrapper.find('[data-test=document-body]').exists()).toBe(false);
        expect(wrapper.find('[data-test=restore-version]').exists()).toBe(true);
    });

    it('lets guests only read and download', () => {
        guest = { affairId: 'a1' };
        const wrapper = page({ versions: [], can: { update: false } });
        expect(wrapper.find('[data-test=edit-document]').exists()).toBe(false);
        expect(wrapper.find('[data-test=pin]').exists()).toBe(false);
        expect(wrapper.find('[data-test=toggle-history]').exists()).toBe(false);
        expect(
            wrapper.find('[data-test=download-markdown]').attributes('href'),
        ).toBe('/guest/a1/documents/d1/markdown');
    });
});
