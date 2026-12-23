/** A task (D-108). */
export type TaskItem = {
    id: string;
    title: string;
    body: string | null;
    assignee: { id: number; name: string } | null;
    dueOn: string | null;
    overdue: boolean;
    done: boolean;
    doneAt: string | null;
    affair: { id: string; title: string; shortNumber: string | null } | null;
    vote: {
        id: string;
        title: string;
        council: string;
        committee: boolean;
    } | null;
    person: { id: number; name: string } | null;
    can: { update: boolean; complete: boolean; delete: boolean };
};

/** What a new task is linked to, from where it is created. */
export type TaskContext = {
    affair?: { id: string; label: string } | null;
    vote?: { id: string; label: string } | null;
    person?: { id: number; label: string } | null;
};
