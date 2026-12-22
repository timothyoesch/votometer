<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { MailWarning } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { send } from '@/routes/verification';

/**
 * For accounts with an unconfirmed address, e.g. created through a copied
 * invitation link (D-092). They can work in their workspace meanwhile.
 */
const page = usePage();
const unverified = computed(
    () => !!page.props.auth?.user && !page.props.auth.user.email_verified_at,
);

const sending = ref(false);
const sent = ref(false);
const resend = () => {
    sending.value = true;
    router.post(
        send().url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (sent.value = true),
            onFinish: () => (sending.value = false),
        },
    );
};
</script>

<template>
    <div
        v-if="unverified"
        class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
        role="status"
        data-test="email-unverified-banner"
    >
        <p class="flex min-w-0 flex-1 items-center gap-2">
            <MailWarning class="size-4 shrink-0" aria-hidden="true" />
            <span>{{ $t('auth.unverifiedBanner.text') }}</span>
        </p>
        <span v-if="sent" class="font-medium" data-test="verification-sent">{{
            $t('auth.unverifiedBanner.sent')
        }}</span>
        <Button
            v-else
            size="sm"
            variant="outline"
            :disabled="sending"
            data-test="resend-verification"
            @click="resend"
        >
            {{ $t('auth.unverifiedBanner.resend') }}
        </Button>
    </div>
</template>
