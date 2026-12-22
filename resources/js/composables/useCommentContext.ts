import type { InjectionKey } from 'vue';
import { inject, provide } from 'vue';

/**
 * The Entscheid whose page a comment is written on (D-103). Comments on a
 * Kommissions-Entscheid stay in its context and never show elsewhere.
 */
export type CommentContext = { voteId: string; committee: boolean };

const key: InjectionKey<CommentContext | null> = Symbol('commentContext');

export function provideCommentContext(context: CommentContext | null): void {
    provide(key, context);
}

export function useCommentContext(): CommentContext | null {
    return inject(key, null);
}
