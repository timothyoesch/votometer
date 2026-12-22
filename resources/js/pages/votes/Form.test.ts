// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { defineComponent, h, reactive } from 'vue';
import { i18n } from '@/i18n';
import type { VoteItem } from '@/types';
import Form from './Form.vue';

/** What the form sent. */
const sent = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { currentWorkspace: { slug: 'ws' } } }),
    useForm: (data: Record<string, unknown>) => {
        let transform = (d: Record<string, unknown>): object => d;
        const form: Record<string, unknown> = reactive({
            ...data,
            errors: {},
            processing: false,
            transform: (callback: typeof transform) => {
                transform = callback;
                return form;
            },
            post: (url: string) => sent(url, transform({ ...form })),
            patch: (url: string) => sent(url, transform({ ...form })),
        });
        return form;
    },
}));

const doc = {
    type: 'doc',
    content: [
        { type: 'paragraph', content: [{ type: 'text', text: 'Streichen.' }] },
    ],
};
/** The editor itself is tested with the comments. */
const RichTextEditor = defineComponent({
    setup(_, { expose }) {
        expose({ isEmpty: () => false, json: () => doc });
        return () => h('div', { 'data-test': 'editor' });
    },
});

const open = (vote: VoteItem | null = null) =>
    mount(Form, {
        props: {
            affair: { id: 'a1', title: 'Importverbot', shortNumber: '25.059' },
            vote,
            options: {
                councils: { NR: 'Nationalrat', SR: 'Ständerat' },
                types: { abstimmung: 'Abstimmung', antrag: 'Antrag' },
                statuses: {
                    abstimmung: {
                        geplant: 'Geplant',
                        entschieden: 'Entschieden',
                    },
                    antrag: {
                        geplant: 'Geplant',
                        eingereicht: 'Eingereicht',
                        entschieden: 'Entschieden',
                        zurueckgezogen: 'Zurückgezogen',
                    },
                },
                authors: {
                    NR: [{ value: '7', label: 'Rosenwasser Anna' }],
                    SR: [],
                },
                kinds: { gesamt: 'Gesamtabstimmung', detail: 'Detailberatung' },
                positions: { yes: 'Ja', no: 'Nein' },
                majorityRules: { simple: 'Einfaches Mehr' },
                bills: [],
            },
        },
        global: {
            plugins: [i18n],
            stubs: { RichTextEditor },
        },
    });
type Page = ReturnType<typeof open>;

const status = (page: Page) =>
    page.find<HTMLSelectElement>('#status').element.value;
const submit = async (page: Page) => {
    await page.find('#title').setValue('Einzelantrag');
    await page.find('form').trigger('submit');
    return sent.mock.calls[0][1] as Record<string, unknown>;
};

beforeEach(() => sent.mockReset());

describe('the type of an Entscheid', () => {
    it('starts as a planned Abstimmung without Antrag fields', async () => {
        const page = open();
        expect(
            page.find<HTMLInputElement>('[data-test="type-abstimmung"]').element
                .checked,
        ).toBe(true);
        expect(page.find('[data-test="antrag-fields"]').exists()).toBe(false);
        expect(page.findAll('#status option').map((o) => o.text())).toEqual([
            'Geplant',
            'Entschieden',
        ]);

        expect(await submit(page)).toMatchObject({
            type: 'abstimmung',
            status: 'geplant',
            author_person_id: null,
            submitted_on: null,
            text: null,
        });
    });

    it('asks an Antrag for author, date and text, and sends them', async () => {
        const page = open();
        await page.find('[data-test="type-antrag"]').setValue(true);
        expect(page.find('[data-test="antrag-fields"]').exists()).toBe(true);
        await page.find('#status').setValue('eingereicht');
        await page.find('#submitted_on').setValue('2026-12-10');
        (
            page.vm as unknown as { form: { author_person_id: string } }
        ).form.author_person_id = '7';

        expect(await submit(page)).toMatchObject({
            type: 'antrag',
            status: 'eingereicht',
            author_person_id: 7,
            submitted_on: '2026-12-10',
            text: doc,
        });
    });

    it('falls back to «Geplant» when the new type lacks the status', async () => {
        const page = open();
        await page.find('[data-test="type-antrag"]').setValue(true);
        await page.find('#status').setValue('zurueckgezogen');
        await page.find('[data-test="type-abstimmung"]').setValue(true);
        expect(status(page)).toBe('geplant');

        // «Entschieden» exists for both and stays.
        await page.find('[data-test="type-antrag"]').setValue(true);
        await page.find('#status').setValue('entschieden');
        await page.find('[data-test="type-abstimmung"]').setValue(true);
        expect(status(page)).toBe('entschieden');
    });

    it('drops the author when the council changes', async () => {
        const page = open();
        const form = (
            page.vm as unknown as { form: { author_person_id: string } }
        ).form;
        await page.find('[data-test="type-antrag"]').setValue(true);
        form.author_person_id = '7';
        await page.find('#council').setValue('SR');
        expect(form.author_person_id).toBe('');
    });
});
