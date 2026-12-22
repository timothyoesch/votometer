// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import Committee from './Committee.vue';

const postJson = vi.fn();
vi.mock('@/lib/http', async (original) => ({
    ...(await original<typeof import('@/lib/http')>()),
    postJson: (...args: unknown[]) => postJson(...args),
}));

const posted = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    setLayoutProps: () => undefined,
    router: { post: (...args: unknown[]) => posted(...args) },
}));

const agreement = {
    title: 'Kommissions-Vereinbarung',
    version: 1,
    draft: 'Entwurf – rechtliche Prüfung ausstehend',
    html: '<p>Vertraulich.</p>',
    statements: ['Erste Aussage', 'Zweite Aussage'],
    questions: [
        { question: 'Frage eins?', options: ['A', 'B', 'C'] },
        { question: 'Frage zwei?', options: ['D', 'E'] },
    ],
};

const open = (props: Record<string, unknown> = {}) =>
    mount(Committee, {
        props: {
            agreement,
            acceptedAt: null,
            newVersion: false,
            twoFactor: true,
            ...props,
        },
        global: {
            plugins: [i18n],
            stubs: { Link: { template: '<a><slot /></a>' } },
        },
    });
type Page = ReturnType<typeof open>;

const confirmStatements = async (page: Page) => {
    for (const i of [0, 1])
        await page.find(`[data-test="statement-${i}"]`).setValue(true);
};
const answer = async (page: Page, option: number) => {
    await page.find(`[data-test="option-${option}"]`).setValue(true);
    await page.find('[data-test="check-answer"]').trigger('click');
    await flushPromises();
};

beforeEach(() => {
    postJson.mockReset();
    posted.mockReset();
});

describe('the Kommissions-Vereinbarung', () => {
    it('shows the draft notice and asks for the statements first', async () => {
        const page = open();
        expect(page.find('[data-test="agreement-draft"]').text()).toContain(
            'Entwurf',
        );
        expect(page.find('[data-test="case-0"]').exists()).toBe(false);
        expect(
            page.find<HTMLButtonElement>('[data-test="accept-agreement"]')
                .element.disabled,
        ).toBe(true);

        await confirmStatements(page);
        expect(page.find('[data-test="case-0"]').text()).toContain(
            'Frage eins?',
        );
    });

    it('explains a wrong answer and asks the question again', async () => {
        postJson.mockResolvedValueOnce({
            correct: false,
            explanation: 'Darum nicht.',
        });
        const page = open();
        await confirmStatements(page);
        await answer(page, 0);

        expect(postJson.mock.calls[0][1]).toEqual({ case: 0, answer: 0 });
        expect(page.find('[data-test="feedback"]').text()).toContain(
            'Leider falsch.',
        );
        expect(page.find('[data-test="feedback"]').text()).toContain(
            'Darum nicht.',
        );
        expect(page.find('[data-test="next-case"]').exists()).toBe(false);

        await page.find('[data-test="retry"]').trigger('click');
        expect(page.find('[data-test="feedback"]').exists()).toBe(false);
        expect(page.find('[data-test="case-0"]').exists()).toBe(true);
        expect(
            page.find<HTMLInputElement>('[data-test="option-0"]').element
                .checked,
        ).toBe(false);
    });

    it('sends statements and right answers once all are answered', async () => {
        postJson
            .mockResolvedValueOnce({ correct: true, explanation: 'Gut.' })
            .mockResolvedValueOnce({ correct: true, explanation: 'Auch gut.' });
        const page = open();
        await confirmStatements(page);
        await answer(page, 2);
        await page.find('[data-test="next-case"]').trigger('click');
        await answer(page, 1);
        await page.find('[data-test="next-case"]').trigger('click');

        expect(page.find('[data-test="cases-done"]').exists()).toBe(true);
        await page.find('[data-test="accept-agreement"]').trigger('click');
        expect(posted.mock.calls[0][1]).toEqual({
            version: 1,
            statements: [true, true],
            answers: [2, 1],
        });
    });

    it('shows a confirmed version and what is still missing', async () => {
        const page = open({
            acceptedAt: '2026-12-12T10:00:00+01:00',
            twoFactor: false,
        });
        expect(page.find('[data-test="agreement-accepted"]').text()).toContain(
            '12.12.2026',
        );
        expect(page.find('[data-test="two-factor-missing"]').exists()).toBe(
            true,
        );
        expect(page.find('[data-test="statement-0"]').exists()).toBe(false);
    });
});
