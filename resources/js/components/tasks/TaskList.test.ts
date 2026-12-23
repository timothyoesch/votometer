// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import type { TaskItem } from '@/types';
import TaskList from './TaskList.vue';

const patch = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { id: 1 } } } }),
    router: {
        patch: (...args: unknown[]) => patch(...args),
        post: vi.fn(),
        delete: vi.fn(),
    },
}));

const task = (extra: Partial<TaskItem> = {}): TaskItem => ({
    id: 't1',
    title: 'Nachfragen',
    body: null,
    assignee: { id: 1, name: 'Pia Patin' },
    dueOn: '2027-01-05',
    overdue: true,
    done: false,
    doneAt: null,
    affair: { id: 'a1', title: 'Pelzimport', shortNumber: '25.059' },
    vote: null,
    person: { id: 7, name: 'Anna Muster' },
    can: { update: true, complete: true, delete: true },
    ...extra,
});

const list = (tasks: TaskItem[], hide: ('affair' | 'person')[] = []) =>
    mount(TaskList, {
        props: { workspace: 'ws', tasks, assignees: [], canCreate: true, hide },
        global: {
            plugins: [i18n],
            stubs: { TaskDialog: true, ConfirmDialog: true },
        },
    });

describe('the task list (D-108)', () => {
    it('marks overdue tasks and links what the task is about', () => {
        const page = list([task()]);
        expect(page.find('[data-test="task-due"]').text()).toBe(
            'überfällig seit 05.01.2027',
        );
        expect(page.text()).toContain('25.059');
        expect(page.text()).toContain('Anna Muster');
    });

    it('hides the links that are obvious where it is shown', () => {
        const page = list([task()], ['person']);
        expect(page.text()).not.toContain('Anna Muster');
    });

    it('ticks a task off', async () => {
        const page = list([task()]);
        await page.find('[data-test="task-toggle"]').trigger('change');
        expect(patch).toHaveBeenCalledWith(
            expect.stringContaining('/tasks/t1'),
            { done: true },
            expect.anything(),
        );
    });

    it('keeps done tasks apart, below the open ones', () => {
        const page = list([
            task(),
            task({ id: 't2', title: 'Erledigt', done: true }),
        ]);
        expect(page.findAll('[data-test="task"]')).toHaveLength(1);
        expect(page.findAll('[data-test="task-done"]')).toHaveLength(1);
    });
});
