// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { i18n } from '@/i18n';
import CommentThread from './CommentThread.vue';

const comment = {
    id: 'c1',
    kind: 'note' as const,
    html: '<p>Hallo <strong>Welt</strong></p>',
    json: null,
    author: 'Anna',
    createdAt: '2026-12-14T10:00:00+01:00',
    editedAt: null,
    deleted: false,
    canEdit: false,
    canDelete: false,
    subject: { type: 'affair' as const, id: 'a1', label: null },
    affair: { id: 'a1', title: 'Geschäft', shortNumber: '21.426' },
    contact: null,
    replies: [],
};

describe('CommentThread', () => {
    it('shows comments with the reply button for people who may comment', () => {
        const wrapper = mount(CommentThread, {
            props: {
                comments: [comment],
                workspace: 'ws',
                mentionable: [],
                canComment: true,
            },
            global: { plugins: [i18n] },
        });

        expect(wrapper.find('.comment-body').html()).toContain(
            '<strong>Welt</strong>',
        );
        expect(wrapper.text()).toContain('Antworten');
    });
});
