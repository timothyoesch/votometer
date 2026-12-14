// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { describe, expect, it } from 'vite-plus/test';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { i18n } from '@/i18n';
import type { CommentItem } from '@/types';
import CommentSection from './CommentSection.vue';

let draftEmpty = true;
const ComposerStub = defineComponent({
    name: 'CommentComposer',
    emits: ['done', 'cancel'],
    setup(_, { expose }) {
        expose({ isEmpty: () => draftEmpty });

        return () => h('div', { 'data-test': 'composer-stub' });
    },
});

const mountSection = (comments: CommentItem[] = [], canComment = true) =>
    mount(CommentSection, {
        props: {
            comments,
            workspace: 'ws',
            affairId: 'a1',
            subject: { type: 'affair', id: 'a1' },
            mentionable: [],
            canComment,
        },
        global: {
            plugins: [i18n],
            stubs: { CommentComposer: ComposerStub, CommentThread: true },
        },
    });

describe('CommentSection (D-062)', () => {
    it('shows the form only after «Kommentar schreiben»', async () => {
        const wrapper = mountSection();

        expect(wrapper.find('[data-test="composer-stub"]').exists()).toBe(
            false,
        );
        expect(wrapper.find('[data-test="comments-empty"]').exists()).toBe(
            true,
        );

        await wrapper.find('[data-test="open-composer"]').trigger('click');

        expect(wrapper.find('[data-test="composer-stub"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="open-composer"]').exists()).toBe(
            false,
        );
    });

    it('closes after sending', async () => {
        const wrapper = mountSection();
        await wrapper.find('[data-test="open-composer"]').trigger('click');

        wrapper.findComponent(ComposerStub).vm.$emit('done');
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="composer-stub"]').exists()).toBe(
            false,
        );
    });

    it('closes an empty form at once, but asks before discarding a draft', async () => {
        const wrapper = mountSection();
        await wrapper.find('[data-test="open-composer"]').trigger('click');

        draftEmpty = true;
        wrapper.findComponent(ComposerStub).vm.$emit('cancel');
        await wrapper.vm.$nextTick();
        expect(wrapper.find('[data-test="composer-stub"]').exists()).toBe(
            false,
        );

        await wrapper.find('[data-test="open-composer"]').trigger('click');
        draftEmpty = false;
        wrapper.findComponent(ComposerStub).vm.$emit('cancel');
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="composer-stub"]').exists()).toBe(true);
        expect(wrapper.findComponent(ConfirmDialog).props('open')).toBe(true);

        wrapper.findComponent(ConfirmDialog).vm.$emit('confirm');
        await wrapper.vm.$nextTick();
        expect(wrapper.find('[data-test="composer-stub"]').exists()).toBe(
            false,
        );
        draftEmpty = true;
    });

    it('offers no button without the right to comment', () => {
        const wrapper = mountSection([], false);

        expect(wrapper.find('[data-test="open-composer"]').exists()).toBe(
            false,
        );
    });
});
