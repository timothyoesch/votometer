import { t } from '@/i18n';
import { HttpError } from '@/lib/http';
import type { Stance } from '@/lib/tally';
import type { OfficialDecision, ResultCandidate } from '@/types';

/** IDs are only unique within a council: the councils have different sources. */
export const candidateKey = (c: ResultCandidate): string =>
    `${c.council}:${c.sourceId}`;

/**
 * What to tell people when looking up votes failed. Only messages the server
 * wrote for them, never «Server Error» or «HTTP 500».
 */
export function sourceError(error: unknown): string {
    if (error instanceof HttpError) {
        if (error.status === 429) return t('results.create.tooMany');
        if (error.status === 422 || error.data.reason) return error.message;
    }

    return t('results.create.unavailable');
}

/**
 * What was pasted or dropped, on one line. An input field would join lines
 * without a space: «25.059/31147» and «5» on the next line become 311475.
 * Where only the link itself carries the number, its address is taken.
 */
export function pastedReference(data: DataTransfer): string {
    const oneLine = (text: string) => text.replace(/\s+/g, ' ').trim();
    const plain = oneLine(data.getData('text/plain'));
    if (/\d/.test(plain)) return plain;

    const html = data.getData('text/html');
    const links = html
        ? [
              ...new DOMParser()
                  .parseFromString(html, 'text/html')
                  .querySelectorAll('a[href]'),
          ].map((a) => a.getAttribute('href') ?? '')
        : [];

    return links.length > 0 ? oneLine(links.join(' ')) : plain;
}

/**
 * The stance whose colour and column an official decision takes in the views
 * (D-097). Same as OfficialDecision::stance(); both run the shared table in
 * tests/Fixtures/tally/decisions.json.
 */
const DECISION_STANCE: Record<OfficialDecision, Stance> = {
    yes: 'yes',
    no: 'no',
    abstain: 'abstain',
    present: 'absent',
    absent: 'absent',
    excused: 'absent',
    president: 'unknown',
    resigned: 'unknown',
};

export const decisionStance = (decision: OfficialDecision): Stance =>
    DECISION_STANCE[decision];
