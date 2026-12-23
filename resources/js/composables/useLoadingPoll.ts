import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, watch } from 'vue';
import type { Ref } from 'vue';

/**
 * Reloads parts of a public page while the server is loading them from the
 * parliament sources (D-109): every two seconds, for at most two minutes.
 */
export function useLoadingPoll(
    loading: Ref<boolean>,
    only: string[] = [],
): void {
    let timer: ReturnType<typeof setInterval> | null = null;
    let tries = 0;

    const stop = () => {
        if (timer) clearInterval(timer);
        timer = null;
    };
    const start = () => {
        if (timer) return;
        tries = 0;
        timer = setInterval(() => {
            if (++tries > 60) return stop();
            router.reload(only.length ? { only } : {});
        }, 2000);
    };

    watch(loading, (isLoading) => (isLoading ? start() : stop()), {
        immediate: true,
    });
    onBeforeUnmount(stop);
}
