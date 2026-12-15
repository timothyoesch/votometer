/** The invite-link guest using the page (D-071). */
export type GuestIdentity = {
    id: string;
    name: string;
    affairId: string;
    canEdit: boolean;
};

export type GuestItem = {
    id: string;
    name: string;
    lastSeenAt: string | null;
    banned: boolean;
    claimed: boolean;
    claimedBy: string | null;
};

export type InviteLinkItem = {
    id: string;
    label: string;
    role: 'editor' | 'viewer';
    roleLabel: string;
    maxUses: number | null;
    useCount: number;
    expiresAt: string | null;
    createdAt: string | null;
    createdBy: string | null;
    status: 'open' | 'expired' | 'full' | 'revoked';
    guests: GuestItem[];
};
