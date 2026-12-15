// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { reactive } from 'vue';
import { i18n } from '@/i18n';
import { HttpError } from '@/lib/http';
import type { ResultCandidate, VoteItem } from '@/types';
import Create from './Create.vue';

const postJson = vi.fn();
const getJson = vi.fn();
vi.mock('@/lib/http', async (original) => ({
    ...(await original<typeof import('@/lib/http')>()),
    postJson: (...args: unknown[]) => postJson(...args),
    getJson: (...args: unknown[]) => getJson(...args),
}));

/** What the form sent. */
const sent = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { currentWorkspace: { slug: 'ws' } } }),
    useForm: (data: Record<string, unknown>) => {
        let transform = (d: object): object => d;
        const form: Record<string, unknown> = reactive({
            ...data,
            errors: {},
            processing: false,
            clearErrors: () => undefined,
            transform: (callback: typeof transform) => {
                transform = callback;
                return form;
            },
            post: (url: string) =>
                sent(
                    url,
                    transform({
                        title: form.title,
                        majority_rule: form.majority_rule,
                    }),
                ),
        });
        return form;
    },
}));

const candidate = (over: Partial<ResultCandidate> = {}): ResultCandidate => ({
    source: 'odata',
    sourceId: '34887',
    council: 'NR',
    reference: '25.059/31147',
    votedAt: '2025-09-17T10:00:00+02:00',
    billNumber: 1,
    subject: 'Art. 14b',
    meaningYes: 'Mehrheit',
    meaningNo: 'Minderheit',
    title: 'Art. 14b',
    majorityRule: 'simple',
    resultId: null,
    ...over,
});
const vote = {
    id: 'v1',
    council: 'NR',
    title: 'Gesamtabstimmung',
    majorityRule: 'simple',
    majorityRuleLabel: 'Einfaches Mehr',
} as VoteItem;

const open = (
    props: { vote?: VoteItem | null; reference?: string | null } = {},
) =>
    mount(Create, {
        props: {
            affair: { id: 'a1', title: 'Importverbot', shortNumber: '25.059' },
            vote: null,
            reference: null,
            options: {
                councils: { NR: 'Nationalrat', SR: 'Ständerat' },
                majorityRules: {
                    simple: 'Einfaches Mehr',
                    absolute_members: 'Mehrheit aller Mitglieder',
                },
            },
            ...props,
        },
        global: {
            plugins: [i18n],
            stubs: {
                Link: { props: ['href'], template: '<a><slot /></a>' },
            },
        },
    });
type Page = ReturnType<typeof open>;

const paste = async (page: Page, plain: string) => {
    await page.find('#reference').trigger('paste', {
        clipboardData: {
            getData: (type: string) => (type === 'text/plain' ? plain : ''),
        },
    });
    await flushPromises();
};
const submitButton = (page: Page) =>
    page.find<HTMLButtonElement>('[data-test="add-result"]');

beforeEach(() => {
    postJson.mockReset();
    getJson.mockReset();
    sent.mockReset();
});

describe('adding a result by reference', () => {
    it('asks nobody before people do something', async () => {
        const page = open();
        await flushPromises();
        expect(postJson).not.toHaveBeenCalled();
        expect(getJson).not.toHaveBeenCalled();
        expect(submitButton(page).element.disabled).toBe(true);
    });

    it('searches as soon as something is pasted, and adds it', async () => {
        postJson.mockResolvedValue({ candidates: [candidate()] });
        const page = open();
        await paste(page, 'namentlich - nominatif:\n25.059/31147');

        expect(postJson.mock.calls[0][1]).toEqual({
            reference: 'namentlich - nominatif: 25.059/31147',
        });
        expect(page.find('[data-test="found"]').text()).toContain('Art. 14b');
        expect(page.find<HTMLInputElement>('#result-title').element.value).toBe(
            'Art. 14b',
        );

        await page.find('form').trigger('submit');
        expect(sent.mock.calls[0][1]).toEqual({
            title: 'Art. 14b',
            majority_rule: 'simple',
            council: 'NR',
            source_id: '34887',
            vote_id: null,
        });
    });

    it('preselects the majority of all members, visibly', async () => {
        postJson.mockResolvedValue({
            candidates: [candidate({ majorityRule: 'absolute_members' })],
        });
        const page = open();
        await paste(page, '31147');
        expect(
            page.find<HTMLSelectElement>('#result-majority').element.value,
        ).toBe('absolute_members');
        expect(page.text()).toContain('Ausgabenbremse');
    });

    it('keeps the text next to a mistake and shows the way to the right affair', async () => {
        postJson.mockRejectedValue(
            new HttpError(422, {
                message: '«26.042/8755» gehört zum Geschäft 26.042.',
                reason: 'other_affair',
                reference: '26.042/8755',
                otherNumber: '26.042',
                affair: { id: 'a2', shortNumber: '26.042', title: 'Anderes' },
            }),
        );
        const page = open();
        await paste(page, '26.042/8755');
        expect(page.find<HTMLInputElement>('#reference').element.value).toBe(
            '26.042/8755',
        );
        expect(page.find('[data-test="reference-mistake"]').text()).toContain(
            'gehört zum Geschäft 26.042',
        );
        expect(page.find('[data-test="go-to-affair"]').text()).toBe(
            'Im Geschäft 26.042 hinzufügen',
        );

        // Correcting it: the old message no longer stands.
        await page.find('#reference').setValue('25.059/31147');
        expect(page.find('[data-test="reference-mistake"]').exists()).toBe(
            false,
        );
    });

    it('never adds the earlier find after the text was changed', async () => {
        postJson.mockResolvedValue({ candidates: [candidate()] });
        const page = open();
        await paste(page, '31147');
        await page.find('#reference').setValue('31148');
        expect(page.find('[data-test="found"]').exists()).toBe(false);
        expect(submitButton(page).element.disabled).toBe(true);
    });

    it('ignores an answer that arrives late', async () => {
        let answerFirst: (value: unknown) => void = () => undefined;
        postJson
            .mockReturnValueOnce(new Promise((r) => (answerFirst = r)))
            .mockResolvedValueOnce({
                candidates: [candidate({ subject: 'Zweite' })],
            });
        const page = open();
        await paste(page, '1');
        await paste(page, '2');
        answerFirst({ candidates: [candidate({ subject: 'Erste' })] });
        await flushPromises();
        expect(page.find('[data-test="found"]').text()).toContain('Zweite');
    });

    it('asks which council when both have the number', async () => {
        postJson.mockResolvedValue({
            candidates: [
                candidate({ subject: 'Im Nationalrat' }),
                candidate({ council: 'SR', sourceId: '9' }),
            ],
        });
        const page = open();
        await paste(page, '8620');
        expect(submitButton(page).element.disabled).toBe(true);
        await page.findAll('input[name="candidate"]')[1].setValue(true);
        await page.find('form').trigger('submit');
        expect(sent.mock.calls[0][1]).toMatchObject({
            council: 'SR',
            source_id: '9',
        });
    });

    it('searches right away for a reference carried over', async () => {
        postJson.mockResolvedValue({ candidates: [candidate()] });
        const page = open({ reference: '25.059/31147' });
        await flushPromises();
        expect(page.find('[data-test="found"]').exists()).toBe(true);
    });

    it('does not add a result twice, but shows where it is', async () => {
        postJson.mockResolvedValue({
            candidates: [candidate({ resultId: 'r1' })],
        });
        const page = open();
        await paste(page, '31147');
        expect(page.find('[data-test="already-added"]').exists()).toBe(true);
        expect(submitButton(page).element.disabled).toBe(true);
    });
});

describe('for a vote', () => {
    it('links a result, also one that was added before', async () => {
        postJson.mockResolvedValue({
            candidates: [candidate({ resultId: 'r1' })],
        });
        const page = open({ vote });
        await paste(page, '31147');
        expect(submitButton(page).text()).toBe('Hinzufügen und verknüpfen');
        expect(page.find('#result-title').exists()).toBe(false);
        await page.find('form').trigger('submit');
        expect(sent.mock.calls[0][1]).toMatchObject({ vote_id: 'v1' });
    });

    it('refuses a vote of the other council', async () => {
        postJson.mockResolvedValue({
            candidates: [candidate({ council: 'SR' })],
        });
        const page = open({ vote });
        await paste(page, '8620');
        expect(page.find('[data-test="wrong-council"]').text()).toContain(
            'im Ständerat statt',
        );
        expect(submitButton(page).element.disabled).toBe(true);
    });
});

describe('choosing from the list', () => {
    const loadList = async (page: Page) => {
        await page.find('[data-test="open-list"]').trigger('click');
        await page.find('[data-test="load-list"]').trigger('click');
        await flushPromises();
    };

    it('loads the votes only on click, and drops a choice the search hides', async () => {
        getJson.mockResolvedValue({
            candidates: Array.from({ length: 6 }, (_, i) =>
                candidate({ sourceId: String(i), subject: `Artikel x${i}` }),
            ),
        });
        const page = open();
        await loadList(page);
        expect(getJson.mock.calls[0][0]).toContain('council=NR');

        await page.findAll('input[name="candidate"]')[2].setValue(true);
        expect(submitButton(page).element.disabled).toBe(false);
        const search = page.find(
            '[placeholder="Suchen, z. B. Gesamtabstimmung"]',
        );
        await search.setValue('artikel x4');
        expect(page.findAll('input[name="candidate"]')).toHaveLength(1);
        expect(submitButton(page).element.disabled).toBe(true);
    });

    it('starts over for the other council', async () => {
        getJson.mockResolvedValue({ candidates: [candidate()] });
        const page = open();
        await loadList(page);
        await page.find('input[name="candidate"]').setValue(true);
        await page.find('#result-council').setValue('SR');
        expect(page.find('input[name="candidate"]').exists()).toBe(false);
        expect(submitButton(page).element.disabled).toBe(true);
    });
});
