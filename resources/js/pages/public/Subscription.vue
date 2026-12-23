<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import { show } from '@/routes/public/affairs';

/**
 * Confirm or end a subscription (D-109). A button, not the link alone:
 * mail scanners open links but don't press buttons.
 */
const props = defineProps<{
    action: 'confirm' | 'unsubscribe';
    done: boolean;
    affair: { shortNumber: string; title: string } | null;
    url: string;
}>();

const submit = () => router.post(props.url);
</script>

<template>
    <Head :title="t(`public.subscription.${action}.title`)" />

    <div class="mx-auto max-w-lg space-y-4 py-8" data-test="subscription">
        <h1 class="text-xl font-semibold">
            {{ $t(`public.subscription.${action}.title`) }}
        </h1>
        <p v-if="affair" class="text-sm">
            <Link :href="show(affair.shortNumber)" class="underline"
                ><span class="font-mono">{{ affair.shortNumber }}</span>
                {{ affair.title }}</Link
            >
        </p>
        <p class="text-sm" data-test="subscription-state">
            {{ $t(`public.subscription.${action}.${done ? 'done' : 'ask'}`) }}
        </p>
        <Button v-if="!done" data-test="subscription-submit" @click="submit">{{
            $t(`public.subscription.${action}.button`)
        }}</Button>
    </div>
</template>
