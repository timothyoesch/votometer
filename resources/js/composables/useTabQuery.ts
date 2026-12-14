import { ref, watch } from 'vue';
import type { Ref } from 'vue';

/**
 * The selected tab, kept in `?tab=` (without an Inertia visit), so a reload
 * or a shared link opens the same tab. The first tab is the default and is
 * left out of the URL.
 */
export function useTabQuery<T extends string>(
    tabs: readonly T[],
    initial?: () => T | null,
): Ref<T> {
    const fallback = tabs[0];
    const read = (): T => {
        if (typeof window === 'undefined') return fallback;
        const forced = initial?.();
        if (forced) return forced;
        const requested = new URLSearchParams(window.location.search).get(
            'tab',
        ) as T | null;

        return requested && tabs.includes(requested) ? requested : fallback;
    };

    const tab = ref(read()) as Ref<T>;

    watch(tab, (value) => {
        const url = new URL(window.location.href);
        if (value === fallback) url.searchParams.delete('tab');
        else url.searchParams.set('tab', value);
        url.hash = '';
        window.history.replaceState(window.history.state, '', url);
    });

    return tab;
}
