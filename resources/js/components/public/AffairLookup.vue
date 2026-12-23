<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { lookup } from '@/routes/public';

/** Find a Geschäft by its number, e.g. 21.426 (D-109). */
withDefaults(defineProps<{ compact?: boolean }>(), { compact: false });

const page = usePage();
const number = ref('');
const error = computed(
    () => (page.props.errors as Record<string, string>)?.nummer,
);
const go = () =>
    router.get(lookup({ query: { nummer: number.value.trim() } }).url);
</script>

<template>
    <form
        class="flex items-start gap-2"
        role="search"
        data-test="affair-lookup"
        @submit.prevent="go"
    >
        <div class="grid gap-1">
            <label
                :for="compact ? 'lookup-compact' : 'lookup'"
                class="sr-only"
                >{{ $t('public.lookup.label') }}</label
            >
            <Input
                :id="compact ? 'lookup-compact' : 'lookup'"
                v-model="number"
                inputmode="decimal"
                :placeholder="$t('public.lookup.placeholder')"
                :class="compact ? 'h-9 w-32' : 'w-48'"
                required
            />
            <p
                v-if="error && !compact"
                class="text-xs text-rose-700 dark:text-rose-400"
            >
                {{ error }}
            </p>
        </div>
        <Button
            type="submit"
            :size="compact ? 'icon' : 'default'"
            :variant="compact ? 'ghost' : 'default'"
            :aria-label="$t('public.lookup.submit')"
        >
            <Search class="size-4" />
            <span v-if="!compact">{{ $t('public.lookup.submit') }}</span>
        </Button>
    </form>
</template>
