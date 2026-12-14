export type Mentionable = { id: number; name: string };

export type CommentItem = {
    id: string;
    kind: 'note' | 'contact_log';
    html: string | null;
    json: Record<string, unknown> | null;
    author: string;
    createdAt: string | null;
    editedAt: string | null;
    deleted: boolean;
    canEdit: boolean;
    canDelete: boolean;
    subject: {
        type: 'affair' | 'vote' | 'scenario' | 'person';
        id: string;
        label: string | null;
    };
    /** null: general note about a person (D-058). */
    affair: { id: string; title: string; shortNumber: string | null } | null;
    contact: {
        date: string | null;
        channel: string | null;
        stance: string | null;
        vote: string | null;
    } | null;
    replies?: CommentItem[];
};
