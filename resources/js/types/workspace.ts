export type WorkspaceRole = 'owner' | 'editor' | 'viewer';

export type WorkspaceSummary = {
    id: string;
    name: string;
    slug: string;
    role: WorkspaceRole;
};

export type CurrentWorkspace = WorkspaceSummary & {
    /** Kommissionsarbeit with Kreise (D-102). */
    committeeWork: boolean;
    can: {
        update: boolean;
        inviteMembers: boolean;
        manageMembers: boolean;
    };
};
