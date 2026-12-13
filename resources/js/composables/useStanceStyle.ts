import type { OurPosition, Stance } from '@/lib/tally';

/**
 * Colours relative to our position (PLAN.md §3.4): green = for us, red =
 * against us, light = leaning. The raw Ja/Nein is always shown as text too.
 */
type Style = {
    chip: string;
    fill: string;
    text: string;
    forUs: boolean | null;
};

const FOR = { firm: '#059669', lean: '#a7f3d0' };
const AGAINST = { firm: '#e11d48', lean: '#fecdd3' };

export function stanceStyle(stance: Stance, ourPosition: OurPosition): Style {
    const usYes = ourPosition === 'yes';

    switch (stance) {
        case 'yes':
        case 'no': {
            const forUs = (stance === 'yes') === usYes;
            return {
                chip: forUs
                    ? 'bg-emerald-600 text-white'
                    : 'bg-rose-600 text-white',
                fill: forUs ? FOR.firm : AGAINST.firm,
                text: '#ffffff',
                forUs,
            };
        }
        case 'lean_yes':
        case 'lean_no': {
            const forUs = (stance === 'lean_yes') === usYes;
            return {
                chip: forUs
                    ? 'bg-emerald-200 text-emerald-950'
                    : 'bg-rose-200 text-rose-950',
                fill: forUs ? FOR.lean : AGAINST.lean,
                text: '#111827',
                forUs,
            };
        }
        case 'abstain':
            return {
                chip: 'bg-amber-200 text-amber-950',
                fill: '#fde68a',
                text: '#111827',
                forUs: null,
            };
        case 'absent':
            return {
                chip: 'bg-slate-300 text-slate-800 dark:bg-slate-600 dark:text-slate-100',
                fill: '#94a3b8',
                text: '#111827',
                forUs: null,
            };
        default:
            return {
                chip: 'border border-dashed border-muted-foreground/50 text-muted-foreground',
                fill: '#ffffff',
                text: '#6b7280',
                forUs: null,
            };
    }
}

/** Keyboard 1–7 (PLAN.md §6.2). */
export const STANCE_KEYS: Stance[] = [
    'yes',
    'lean_yes',
    'abstain',
    'lean_no',
    'no',
    'absent',
    'unknown',
];

/** Click order: unknown → yes → lean_yes → abstain → lean_no → no → absent → unknown. */
export function nextStance(stance: Stance): Stance {
    const order: Stance[] = [
        'unknown',
        'yes',
        'lean_yes',
        'abstain',
        'lean_no',
        'no',
        'absent',
    ];
    return order[(order.indexOf(stance) + 1) % order.length];
}
