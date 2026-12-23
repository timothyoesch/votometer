// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import { HttpError } from '@/lib/http';
import ReferenceField from './ReferenceField.vue';

/** What was asked, and what the server answers. */
let calls: unknown[][] = [];
let answer: () => Promise<unknown> = async () => ({ candidates: [] });
vi.mock('@/lib/http', async (original) => ({
    ...(await original<typeof import('@/lib/http')>()),
    postJson: (...args: unknown[]) => {
        calls.push(args);
        return answer();
    },
}));

const render = (props: Record<string, unknown>) =>
    mount(ReferenceField, {
        props: { params: { workspace: 'ws' }, ...props },
        global: { plugins: [i18n], stubs: { Link: true } },
    });

const search = async (
    wrapper: ReturnType<typeof render>,
    reference: string,
) => {
    await wrapper.find('[data-test="reference"]').setValue(reference);
    await wrapper.find('[data-test="look-up"]').trigger('click');
    await flushPromises();
};

describe('ReferenceField without an affair (D-095)', () => {
    beforeEach(() => {
        calls = [];
        answer = async () => ({ candidates: [] });
    });

    it('asks the given address and sends the extra fields along', async () => {
        const wrapper = render({
            lookupUrl: '/w/ws/results/lookup',
            extra: { short_number: '25.059' },
        });

        await search(wrapper, '31147');

        expect(calls).toEqual([
            [
                '/w/ws/results/lookup',
                { reference: '31147', short_number: '25.059' },
            ],
        ]);
    });

    it('tells why nothing was found, and forgets it when the text changes', async () => {
        answer = async () => {
            throw new HttpError(422, {
                message: 'Es fehlt die Nummer des Geschäfts.',
                reason: 'affair_needed',
            });
        };
        const wrapper = render({ lookupUrl: '/w/ws/results/lookup' });

        await search(wrapper, '8620');

        expect(wrapper.emitted('mistake')?.at(-1)).toEqual(['affair_needed']);
        expect(
            wrapper.find('[data-test="reference-mistake"]').text(),
        ).toContain('Es fehlt die Nummer des Geschäfts.');

        await wrapper.find('[data-test="reference"]').setValue('8621');
        expect(wrapper.emitted('mistake')?.at(-1)).toEqual([null]);
        expect(wrapper.find('[data-test="reference-mistake"]').exists()).toBe(
            false,
        );
    });
});
