// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { reactive } from 'vue';
import { i18n } from '@/i18n';
import type { CircleCommitteeOption } from '@/types';
import CircleDialog from './CircleDialog.vue';

const sent = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    useForm: (data: Record<string, unknown>) => {
        const form: Record<string, unknown> = reactive({
            ...data,
            errors: {},
            processing: false,
            clearErrors: () => undefined,
            post: (url: string) =>
                sent('post', url, {
                    name: form.name,
                    committees: form.committees,
                }),
            patch: (url: string) =>
                sent('patch', url, {
                    name: form.name,
                    committees: form.committees,
                }),
        });
        return form;
    },
}));

const committees: CircleCommitteeOption[] = [
    {
        id: 1,
        abbreviation: 'SGK-N',
        name: 'Gesundheit NR',
        council: 'NR',
        parentId: null,
    },
    {
        id: 2,
        abbreviation: 'WAK-N',
        name: 'Wirtschaft NR',
        council: 'NR',
        parentId: null,
    },
    {
        id: 3,
        abbreviation: 'SGK-S',
        name: 'Gesundheit SR',
        council: 'SR',
        parentId: null,
    },
    {
        id: 4,
        abbreviation: 'SGK-N SUBKO 20.473',
        name: 'Subkommission Cannabisregulierung',
        council: 'NR',
        parentId: 1,
    },
];

const open = (
    circle: Parameters<typeof mount>[1] extends never ? never : unknown = null,
) =>
    mount(CircleDialog, {
        props: { slug: 'ws', circle: circle as never, committees, open: false },
        global: { plugins: [i18n] },
        attachTo: document.body,
    });

beforeEach(() => {
    sent.mockReset();
    document.body.innerHTML = '';
});

const find = <T extends Element = HTMLElement>(selector: string) =>
    document.querySelector<T>(selector);

describe('the Kreis dialog', () => {
    it('selects all Kommissionen of a council and creates the Kreis', async () => {
        const dialog = open();
        await dialog.setProps({ open: true });
        await flushPromises();

        const name = find<HTMLInputElement>('#circle-name')!;
        name.value = 'Gesundheit';
        name.dispatchEvent(new Event('input'));
        find<HTMLButtonElement>('[data-test="all-NR"]')!.click();
        await flushPromises();
        find<HTMLInputElement>('[data-test="committee-3"]')!.click();
        await flushPromises();
        find<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));

        expect(sent).toHaveBeenCalledWith('post', '/w/ws/circles', {
            name: 'Gesundheit',
            committees: [1, 4, 2, 3],
        });
        dialog.unmount();
    });

    it('lists a Subkommission under its main committee', async () => {
        const dialog = open();
        await dialog.setProps({ open: true });
        await flushPromises();

        const nr = [
            ...document.querySelectorAll('[data-test="committees-NR"] label'),
        ];
        expect(nr.map((l) => l.querySelector('p')!.textContent)).toEqual([
            'SGK-N',
            'SGK-N SUBKO 20.473',
            'WAK-N',
        ]);
        expect(nr[1].classList.contains('ml-6')).toBe(true);
        dialog.unmount();
    });

    it('searches abbreviation and name, keeping the main committee and the choice', async () => {
        const dialog = open();
        await dialog.setProps({ open: true });
        await flushPromises();
        find<HTMLInputElement>('[data-test="committee-3"]')!.click();
        await flushPromises();

        const search = find<HTMLInputElement>(
            '[data-test="committee-search"]',
        )!;
        search.value = 'cannabis';
        search.dispatchEvent(new Event('input'));
        await flushPromises();

        const shown = [
            ...document.querySelectorAll('label input[type="checkbox"]'),
        ].map((i) => i.getAttribute('data-test'));
        expect(shown).toEqual(['committee-1', 'committee-4']);
        expect(find('[data-test="selected-count"]')!.textContent).toContain(
            '1 ausgewählt',
        );

        // «Alle» takes what is shown.
        find<HTMLButtonElement>('[data-test="all-NR"]')!.click();
        await flushPromises();
        expect(find('[data-test="selected-count"]')!.textContent).toContain(
            '3 ausgewählt',
        );

        search.value = 'zuerich';
        search.dispatchEvent(new Event('input'));
        await flushPromises();
        expect(find('[data-test="no-committee-match"]')).not.toBeNull();
        dialog.unmount();
    });

    it('starts from the Kreis when editing', async () => {
        const dialog = open({
            id: 'c1',
            name: 'Gesundheit',
            committees: [
                {
                    id: 3,
                    abbreviation: 'SGK-S',
                    name: 'Gesundheit SR',
                    active: true,
                },
                {
                    id: 9,
                    abbreviation: 'SGK-S SUBKO',
                    name: 'Aufgelöste Subkommission',
                    active: false,
                },
            ],
            members: [],
        });
        await dialog.setProps({ open: true });
        await flushPromises();

        expect(
            find<HTMLInputElement>('[data-test="committee-3"]')!.checked,
        ).toBe(true);
        expect(
            find<HTMLInputElement>('[data-test="committee-1"]')!.checked,
        ).toBe(false);
        // No longer offered, but still in the Kreis: shown so it can be removed.
        expect(find('[data-test="former-committees"]')!.textContent).toContain(
            'Aufgelöste Subkommission',
        );
        expect(
            find<HTMLInputElement>('[data-test="committee-9"]')!.checked,
        ).toBe(true);
        find<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
        expect(sent.mock.calls[0].slice(0, 2)).toEqual([
            'patch',
            '/w/ws/circles/c1',
        ]);
        dialog.unmount();
    });
});
