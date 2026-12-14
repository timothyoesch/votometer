import type { Stance, Tally } from '@/lib/tally';

export type { Stance, Tally };

export type Member = {
    id: number;
    name: string;
    firstName: string;
    lastName: string;
    canton: string | null;
    parlGroup: {
        id: number;
        abbreviation: string;
        name: string;
        color: string;
    } | null;
    party: string | null;
    gender: 'f' | 'm' | null;
    language: string | null;
    seat: number | null;
    isPresident: boolean;
    portrait: string | null;
    portraitSource: string | null;
    committees: number[];
};

export type AssessmentState = {
    person_id: number;
    stance: Stance;
    confidence: string | null;
    source: string | null;
    note: string | null;
    off_roster: boolean;
    updated_at: string | null;
};

export type AssessmentPatch = {
    person_id: number;
    stance?: Stance;
    confidence?: string | null;
    source?: string | null;
    note?: string | null;
};

export type SeatMap = {
    viewBox: [number, number, number, number];
    seats: {
        seat: number;
        canton: string;
        x: number;
        y: number;
        rotation: number;
    }[];
};

export type TallyOptions = {
    stances: Record<Stance, string>;
    confidence: Record<string, string>;
    sources: Record<string, string>;
    languages: Record<string, string>;
    channels: Record<string, string>;
};

export type ScenarioSummary = {
    id: string;
    name: string;
    isMain: boolean;
    locked: boolean;
};

export type ScenarioDetail = ScenarioSummary & {
    lockedBy: string | null;
    lockedAt: string | null;
    parentName: string | null;
    verification: {
        by: string | null;
        at: string;
        comment: string | null;
        outdated: boolean;
    } | null;
};

export type ScenarioPermissions = {
    assess: boolean;
    createScenario: boolean;
    rename: boolean;
    setMain: boolean;
    lock: boolean;
    unlock: boolean;
    verify: boolean;
    delete: boolean;
    comment: boolean;
    assignOwners: boolean;
};

export type HistoryEvent = {
    id: number;
    at: string;
    by: string | null;
    old: Stance;
    new: Stance;
    confidence: string | null;
    source: string | null;
    note: string | null;
    undo: boolean;
};
