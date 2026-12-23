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

type CommitteeOption = {
    value: string;
    label: string;
    council: string;
    circles: string[];
};
const SPK: CommitteeOption = {
    value: '12',
    label: 'SPK-S',
    council: 'SR',
    circles: ['Staatspolitik'],
};

const open = (
    vote: VoteItem | null = null,
    committees: CommitteeOption[] = [],
) =>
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
                kinds: {
                    gesamt: 'Gesamtabstimmung',
                    detail: 'Detailberatung',
                    minderheit: 'Minderheitsantrag',
                },
                positions: { yes: 'Ja', no: 'Nein' },
                majorityRules: { simple: 'Einfaches Mehr' },
                bills: [],
                committees,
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

describe('who decides (D-103)', () => {
    it("offers no choice without Kommissionen of the user's Kreise", async () => {
        const page = open();
        expect(page.find('[data-test="decider"]').exists()).toBe(false);
        expect(await submit(page)).toMatchObject({ committee_id: null });
    });

    it('lets a Kommission decide: its council, no council-only kinds, a lock', async () => {
        const page = open(null, [SPK]);
        await page.find('#kind').setValue('minderheit');
        await page.find('[data-test="decider-committee"]').setValue(true);

        expect(page.find<HTMLSelectElement>('#kind').element.value).toBe(
            'gesamt',
        );
        expect(page.findAll('#kind option').map((o) => o.text())).toEqual([
            'Gesamtabstimmung',
            'Detailberatung',
        ]);

        const form = (page.vm as unknown as { form: { committee_id: string } })
            .form;
        form.committee_id = '12';
        await page.vm.$nextTick();
        expect(page.find('[data-test="committee-lock"]').text()).toBe(
            'Sichtbar für Kreis Staatspolitik',
        );
        expect(page.find<HTMLSelectElement>('#council').element.disabled).toBe(
            true,
        );

        expect(page.find('[data-test="majority-rule"]').exists()).toBe(false);
        expect(await submit(page)).toMatchObject({
            decider: 'committee',
            committee_id: 12,
            council: 'SR',
            majority_rule: 'simple',
        });
    });

    it('sends no Kommission once the council is chosen again', async () => {
        const page = open(null, [SPK]);
        await page.find('[data-test="decider-committee"]').setValue(true);
        (
            page.vm as unknown as { form: { committee_id: string } }
        ).form.committee_id = '12';
        await page.find('[data-test="decider-council"]').setValue(true);
        expect(await submit(page)).toMatchObject({
            decider: 'council',
            committee_id: null,
        });
    });
});
