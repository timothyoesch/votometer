import type { Outcome, Stance, Tally } from '@/lib/tally';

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
    /** The assumption behind it, in a sentence. */
    description: string | null;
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

export type ScenarioActions = {
    update: boolean;
    setMain: boolean;
    lock: boolean;
    unlock: boolean;
    verify: boolean;
    delete: boolean;
};

/** A scenario in the list of scenarios (ScenarioListPage.php). */
export type ScenarioRow = ScenarioDetail & {
    expected: Outcome;
    open: number;
    createdAt: string | null;
    changedAt: string | null;
    changedBy: string | null;
    can: ScenarioActions;
};

export type ScenarioPermissions = ScenarioActions & {
    assess: boolean;
    createScenario: boolean;
    comment: boolean;
    assignOwners: boolean;
    linkResult: boolean;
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

/** Comparison with the official result (docs/tally.md). */
export type ResultMatch =
    | 'hit'
    | 'surprise'
    | 'deviation'
    | 'open'
    | 'not_rated';

export type OfficialDecision =
    | 'yes'
    | 'no'
    | 'abstain'
    | 'present'
    | 'absent'
    | 'excused'
    | 'president'
    | 'resigned';

export type MatchSummary = {
    hits: number;
    surprises: number;
    deviations: number;
    open: number;
    notRated: number;
    rated: number;
    /** percent; null if nothing could be rated */
    accuracy: number | null;
};

export type ResultRow = {
    personId: number;
    name: string;
    canton: string | null;
    parlGroup: { abbreviation: string; color: string } | null;
    stance: Stance;
    decision: OfficialDecision;
    match: ResultMatch;
};

export type ResultSummary = {
    yes: number;
    no: number;
    outcome: 'accepted' | 'rejected' | 'tie';
    forUs: boolean | null;
};

export type OfficialResult = ResultSummary & {
    votedAt: string | null;
    subject: string | null;
    meaningYes: string | null;
    meaningNo: string | null;
    source: 'odata' | 'openparldata';
    abstain: number;
    absent: number;
    rows: ResultRow[];
    notInCouncil: number;
    scenarios: (MatchSummary & {
        id: string;
        name: string;
        isMain: boolean;
        expected: { yes: number; no: number; result: string };
        changedLater: boolean;
    })[];
};

/** Something a new scenario can start from (CreateScenarioPage.php). */
export type ScenarioSourceItem = {
    type: 'scenario' | 'result';
    /** Scenario ID; for a result, the vote's ID. */
    id: string;
    name: string | null;
    isMain: boolean;
    scope: 'vote' | 'affair' | 'workspace';
    vote: string;
    affair: string;
    date: string | null;
    /** Our position differs, so Ja and Nein probably swap. */
    swap: boolean;
    counts: Partial<Record<Stance, number>>;
};
