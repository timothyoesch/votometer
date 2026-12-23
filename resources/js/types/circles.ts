/** Kreise for Kommissionsarbeit (D-102). */
export type CircleMember = {
    id: number;
    name: string;
    isSelf: boolean;
    /** Accepted the current Kommissions-Vereinbarung. */
    agreement: boolean;
    twoFactor: boolean;
};

export type CircleItem = {
    id: string;
    name: string;
    committees: {
        id: number;
        abbreviation: string;
        name: string;
        /** False once the body no longer exists (e.g. a disbanded Subkommission). */
        active: boolean;
    }[];
    members: CircleMember[];
};

export type CircleCommitteeOption = {
    id: number;
    abbreviation: string;
    name: string;
    council: 'NR' | 'SR';
    /** The main committee, for a Subkommission. */
    parentId: number | null;
};
