/** Interessenbindungen (D-100): parlament.ch register and Lobbywatch.ch. */

export type Effectiveness = 'hoch' | 'mittel' | 'tief';

export type RegisterInterest = {
    organisation: string;
    legalForm: string | null;
    /** «Vorstand, Präsident(in)» */
    role: string | null;
    paid: boolean;
    since: string | null;
};

export type LobbywatchInterest = {
    organisation: string;
    legalForm: string | null;
    role: string | null;
    description: string | null;
    branch: string | null;
    lobbyGroup: string | null;
    effectiveness: Effectiveness | null;
    /** «ehrenamtlich», «bezahlt», «CHF 5’000 pro Jahr»; null if unknown */
    compensation: string | null;
    since: string | null;
};

export type LobbywatchHead = {
    /** Whether Lobbywatch lists the member; url is a search otherwise. */
    listed: boolean;
    url: string;
    total: number;
    counts: Record<Effectiveness, number>;
    branches: { name: string; count: number }[];
};

export type LobbywatchGuest = {
    name: string;
    function: string | null;
    mandates: {
        organisation: string;
        role: string | null;
        branch: string | null;
    }[];
};

/** Person page. */
export type PersonInterests = {
    register: {
        items: RegisterInterest[];
        updatedAt: string | null;
        sourceUrl: string;
    };
    lobbywatch: LobbywatchHead & {
        items: LobbywatchInterest[];
        guests: LobbywatchGuest[];
    };
};

/** Member dialog: the first ties of the register and Lobbywatch's counts. */
export type InterestSummary = {
    register: {
        items: RegisterInterest[];
        total: number;
        sourceUrl: string;
    };
    lobbywatch: LobbywatchHead;
};
