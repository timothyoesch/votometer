// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { defineComponent, h, nextTick } from 'vue';
import { describe, expect, it } from 'vite-plus/test';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { provideCommentContext } from '@/composables/useCommentContext';
import type { CommentContext } from '@/composables/useCommentContext';
import { i18n } from '@/i18n';
import CommentComposer from './CommentComposer.vue';

describe('CommentComposer', () => {
    it('renders the editor and the send button', async () => {
        const wrapper = mount(CommentComposer, {
            props: {
                workspace: 'ws',
                affairId: 'a1',
                subject: { type: 'affair', id: 'a1' },
                mentionable: [{ id: 1, name: 'Anna' }],
            },
            global: { plugins: [i18n] },
            attachTo: document.body,
        });
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(wrapper.find('[data-test="send-comment"]').exists()).toBe(true);
        expect(wrapper.find('.ProseMirror').exists()).toBe(true);
    });
});

describe('CommentComposer: «Betrifft Ratsmitglied» (D-098)', () => {
    const mountWithPeople = (
        resultingVotes = [{ id: 'v1', label: 'NR – Gesamtabstimmung' }],
    ) =>
        mount(CommentComposer, {
            props: {
                workspace: 'ws',
                affairId: 'a1',
                subject: { type: 'affair', id: 'a1' },
                mentionable: [],
                people: [
                    {
                        value: '7',
                        label: 'Muster Anna',
                        description: 'SP · ZH · NR',
                    },
                ],
                resultingVotes,
                channels: { conversation: 'Gespräch' },
                stances: { yes: 'Ja', no: 'Nein' },
            },
            global: { plugins: [i18n] },
            attachTo: document.body,
        });
    const choose = async (
        wrapper: ReturnType<typeof mountWithPeople>,
        person: string,
    ) => {
        wrapper
            .findComponent(SearchableSelect)
            .vm.$emit('update:modelValue', person);
        await nextTick();
    };

    it('offers contact logs only once a member is chosen', async () => {
        const wrapper = mountWithPeople();
        expect(wrapper.find('[data-test=kind-contact]').exists()).toBe(false);

        await choose(wrapper, '7');
        expect(wrapper.find('[data-test=kind-contact]').exists()).toBe(true);
    });

    it('asks for the vote once a resulting Haltung is chosen', async () => {
        const wrapper = mountWithPeople();
        await choose(wrapper, '7');
        await wrapper.find('[data-test=kind-contact]').setValue(true);
        expect(wrapper.find('#contact-vote').exists()).toBe(false);

        await wrapper.find('#contact-stance').setValue('yes');
        expect(wrapper.find('#contact-vote').exists()).toBe(true);
        expect(wrapper.find('#contact-vote').text()).toContain(
            'NR – Gesamtabstimmung',
        );
    });

    it('offers no Haltung without a vote to put it in', async () => {
        const wrapper = mountWithPeople([]);
        await choose(wrapper, '7');
        await wrapper.find('[data-test=kind-contact]').setValue(true);
        expect(wrapper.find('#contact-stance').exists()).toBe(false);
    });
});

describe('CommentComposer in a Kommissions-Entscheid (D-103)', () => {
    const mountIn = (context: CommentContext | null) =>
        mount(
            defineComponent({
                setup() {
                    provideCommentContext(context);
                    return () =>
                        h(CommentComposer, {
                            workspace: 'ws',
                            affairId: 'a1',
                            subject: { type: 'person', id: '7' },
                            mentionable: [],
                        });
                },
            }),
            { global: { plugins: [i18n] } },
        );

    it('reminds to write only one’s own assessments', () => {
        expect(
            mountIn({ voteId: 'v1', committee: true })
                .find('[data-test="committee-reminder"]')
                .text(),
        ).toBe('Nur eigene Einschätzungen – nichts aus der Sitzung.');
    });

    it('stays quiet elsewhere', () => {
        expect(
            mountIn({ voteId: 'v1', committee: false })
                .find('[data-test="committee-reminder"]')
                .exists(),
        ).toBe(false);
        expect(
            mountIn(null).find('[data-test="committee-reminder"]').exists(),
        ).toBe(false);
    });
});
