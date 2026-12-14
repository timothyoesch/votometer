// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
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
