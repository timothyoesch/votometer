import type { InjectionKey } from 'vue';
import { inject, provide } from 'vue';

/**
 * Whether the presiding member votes, as in a Kommission (D-106), for the
 * views that mark them.
 */
const key: InjectionKey<boolean> = Symbol('chairVotes');

export function provideChairVotes(chairVotes: boolean): void {
    provide(key, chairVotes);
}

export function useChairVotes(): boolean {
    return inject(key, false);
}
