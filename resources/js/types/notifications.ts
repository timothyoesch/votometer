/** One workspace's notification preferences (D-107). */
export type NotificationPreferences = {
    mentions: boolean;
    replies: boolean;
    digest_changes: boolean;
    digest_people: boolean;
    digest_followed: boolean;
    digest_tasks: boolean;
};

export type WorkspacePreferences = {
    id: string;
    name: string;
    preferences: NotificationPreferences;
};

/** An entry in the bell; text and place come from the comment if visible. */
export type BellItem = {
    id: string;
    kind: 'mention' | 'reply' | null;
    author: string | null;
    workspace: string | null;
    where: string | null;
    excerpt: string | null;
    gone: boolean;
    url: string | null;
    read: boolean;
    at: string | null;
};
