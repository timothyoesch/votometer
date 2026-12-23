import type { ResultItem, ResultSummary } from './tally';

export type LabelChip = { id: string; name: string; color: string };
export type TopicChip = { id: number; name: string };

export type AffairListItem = {
    id: string;
    shortNumber: string | null;
    title: string;
    type: string | null;
    status: string | null;
    imported: boolean;
    labels: LabelChip[];
    topics: TopicChip[];
    nextVote: {
        id: string;
        title: string;
        council: string;
        plannedDate: string | null;
    } | null;
    updatedAt: string | null;
};

export type VoteType = 'abstimmung' | 'antrag';
export type VoteStatus =
    | 'geplant'
    | 'eingereicht'
    | 'entschieden'
    | 'zurueckgezogen';

/** An Entscheid (D-088): Abstimmung or Antrag. */
export type VoteItem = {
    id: string;
    council: 'NR' | 'SR';
    type: VoteType;
    typeLabel: string;
    status: VoteStatus;
    statusLabel: string;
    title: string;
    description: string | null;
    /** Antrag only (D-101). */
    author: { id: number; name: string } | null;
    submittedOn: string | null;
    textJson: Record<string, unknown> | null;
    textHtml: string | null;
    kind: string;
    kindLabel: string;
    officialBillId: number | null;
    billNumber: string | null;
    plannedDate: string | null;
    rosterDate: string;
    ourPosition: 'yes' | 'no';
    majorityRule: 'simple' | 'absolute_members';
    majorityRuleLabel: string;
    position: number;
    /** Official result, once linked. */
    result: ResultSummary | null;
    /** Kommissions-Entscheid (D-103): only Kreis members see it. */
    committee: VoteCommittee | null;
};

export type VoteCommittee = {
    id: number;
    abbreviation: string;
    name: string;
    /** Kreise whose members see the Entscheid. */
    circles: string[];
};

export type DocumentItem = {
    id: string;
    kind: string;
    kindLabel: string;
    title: string;
    url: string | null;
    file: { name: string; size: number } | null;
    /** Written in Votometer (D-098). */
    isText: boolean;
    isBriefing: boolean;
    createdAt: string | null;
};

export type OfficialTexts = {
    submitted: string | null;
    reason: string | null;
    councilResponse: string | null;
    councilProposal: string | null;
    councilProposalDate: string | null;
    initialSituation: string | null;
};

export type AffairDetail = AffairListItem & {
    typeName: string | null;
    businessTypeId: number | null;
    statusDate: string | null;
    submissionDate: string | null;
    /** The pinned text document (D-098). */
    briefing: { id: string; title: string; html: string } | null;
    curiaVistaUrl: string | null;
    official: {
        submittedBy: string | null;
        submissionCouncil: string | null;
        firstCouncil: string | null;
        department: string | null;
        bills: { id: number; number: string; title: string | null }[];
        rapporteurs: { name: string; bill: string | null }[];
        /** Sanitised HTML from the parliament API (D-061). */
        texts: OfficialTexts;
    } | null;
    documents: DocumentItem[];
    votes: VoteItem[];
    results: ResultItem[];
};

/** «Verlauf (offizielle Daten)» (D-094). */
export type OfficialChangeItem = {
    id: number;
    kind: 'status' | 'title' | 'texts' | 'bills' | 'resolution' | 'result';
    kindLabel: string;
    summary: string;
    /** The source's date, else the day it was found. */
    date: string;
};

export type AffairFormOptions = {
    topics: TopicChip[];
    labels: LabelChip[];
    types: Record<string, string>;
};
