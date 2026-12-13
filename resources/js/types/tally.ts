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
};
