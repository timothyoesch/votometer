import type { SearchableOption } from '@/lib/search';
import type { MajorityRule, Outcome, Stance, Tally } from '@/lib/tally';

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
    /** Kommission: the member this one stands in for (D-106). */
    standsInFor?: string | null;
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
    /** Edit the Entscheid itself (workspace editors and owners). */
    updateVote?: boolean;
    linkResult: boolean;
    /** A Kommissions-Entscheid: its official totals (D-106). */
    enterCommitteeResult?: boolean;
    /** Tasks (D-108). */
    createTasks?: boolean;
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

/** How one member voted. */
export type DecisionRow = {
    personId: number;
    name: string;
    canton: string | null;
    parlGroup: { abbreviation: string; color: string } | null;
    decision: OfficialDecision;
};

export type ResultRow = DecisionRow & {
    stance: Stance;
    match: ResultMatch;
};

export type ResultSummary = {
    yes: number;
    no: number;
    outcome: 'accepted' | 'rejected' | 'tie';
    forUs: boolean | null;
};

export type OfficialResult = ResultSummary & {
    id: string;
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

/** An official result of an affair (ResultPresenter::item). */
export type ResultItem = {
    id: string;
    title: string;
    council: 'NR' | 'SR';
    /** As in the Amtliches Bulletin: «25.059/31147». */
    reference: string | null;
    votedAt: string | null;
    yes: number;
    no: number;
    outcome: ResultSummary['outcome'];
    majorityRule: MajorityRule;
    majorityRuleLabel: string;
};

export type ResultDetail = ResultItem & {
    subject: string | null;
    meaningYes: string | null;
    meaningNo: string | null;
    source: 'odata' | 'openparldata';
    abstain: number;
    absent: number;
};

/** A member who took part, as on the day of the vote (D-097). */
export type ResultMember = Member & { decision: OfficialDecision };

/** A vote of the council that can be added as a result (ResultController). */
export type ResultCandidate = {
    source: string;
    sourceId: string;
    council: 'NR' | 'SR';
    reference: string | null;
    votedAt: string | null;
    billNumber: number | null;
    subject: string | null;
    meaningYes: string | null;
    meaningNo: string | null;
    title: string;
    majorityRule: MajorityRule;
    /** Already added to the affair. */
    resultId: string | null;
};

/** «Resultat importieren» (D-095): a vote with the affair it belongs to. */
export type ImportCandidate = ResultCandidate & {
    affair: {
        /** In this workspace; null if it gets imported with the result. */
        id: string | null;
        shortNumber: string;
        title: string | null;
        /** Entered by hand here: can't have results. */
        manual: boolean;
    };
};

/** Something a new scenario can start from (CreateScenarioPage.php). */
export type ScenarioSourceItem = {
    type: 'scenario' | 'result';
    /** ID of the scenario or of the result. */
    id: string;
    name: string | null;
    isMain: boolean;
    scope: 'vote' | 'affair' | 'workspace';
    /** null: an official result, which needs no vote. */
    vote: string | null;
    affair: string;
    date: string | null;
    /** In the Amtliches Bulletin, only for results. */
    reference: string | null;
    meaningYes: string | null;
    meaningNo: string | null;
    /**
     * Our position differs, so Ja and Nein probably swap. null: nobody said
     * what our position was, so people have to decide.
     */
    swap: boolean | null;
    counts: Partial<Record<Stance, number>>;
};

/** Who takes part in a Kommissions-Entscheid (D-106). */
export type CommitteeRoster = {
    size: number;
    presidingId: number | null;
    chosenPresidingId: number | null;
    substitutions: {
        id: string;
        person: { id: number; name: string };
        substitute: { id: number; name: string };
    }[];
    allowsSubstitutes: boolean;
    canManage: boolean;
    options: {
        presiding: SearchableOption[];
        absent: SearchableOption[];
        substitutes: SearchableOption[];
    } | null;
};

/** The official totals of a Kommission; never individual votes (D-106). */
export type CommitteeResult = {
    yes: number;
    no: number;
    abstain: number;
    outcome: 'accepted' | 'rejected';
    forUs: boolean;
    expected: {
        yes: number;
        no: number;
        result: 'accepted' | 'rejected' | 'tie';
    };
};
