<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/i18n';
import { store } from '@/routes/join';
import { show as terms } from '@/routes/terms';

defineOptions({ layout: { title: t('guests.join.title'), description: '' } });

defineProps<{
    status: 'invalid' | 'join';
    token: string;
    affair?: { title: string; shortNumber: string | null };
    invitedBy?: string | null;
    canEdit?: boolean;
    name?: string | null;
}>();
</script>

<template>
    <Head :title="$t('guests.join.title')" />

    <div v-if="status === 'invalid' || !affair" class="space-y-2 text-center">
        <h2 class="font-medium">{{ $t('guests.join.invalidTitle') }}</h2>
        <p class="text-sm text-muted-foreground">
            {{ $t('guests.join.invalidDescription') }}
        </p>
    </div>

    <div v-else class="flex flex-col gap-6">
        <div class="space-y-1 text-center">
            <p class="text-sm text-muted-foreground">
                {{
                    invitedBy
                        ? $t('guests.join.intro', { name: invitedBy })
                        : $t('guests.join.introAnonymous')
                }}
            </p>
            <p class="font-medium text-balance">
                <span v-if="affair.shortNumber" class="font-mono">{{
                    affair.shortNumber
                }}</span>
                {{ affair.title }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{
                    $t(canEdit ? 'guests.join.canEdit' : 'guests.join.canRead')
                }}
            </p>
        </div>

        <Form
            v-bind="store.form(token)"
            class="grid gap-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">{{ $t('guests.join.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    autofocus
                    minlength="2"
                    maxlength="80"
                    autocomplete="name"
                    :default-value="name ?? ''"
                    :placeholder="$t('fields.fullName')"
                />
                <InputError :message="errors.name" />
            </div>
            <Button type="submit" :disabled="processing" data-test="join">
                <Spinner v-if="processing" />
                {{ $t('guests.join.submit') }}
            </Button>
            <p class="text-center text-xs text-muted-foreground">
                {{ $t('guests.join.confidential') }}
            </p>
            <!-- Guests have no account: a notice, no stored acceptance (D-090). -->
            <i18n-t
                keypath="guests.join.terms"
                tag="p"
                class="text-center text-xs text-muted-foreground"
                data-test="join-terms"
            >
                <template #link>
                    <a
                        :href="terms().url"
                        class="underline underline-offset-2"
                        target="_blank"
                        rel="noopener"
                        >{{ $t('guests.join.termsLink') }}</a
                    >
                </template>
            </i18n-t>
        </Form>
    </div>
</template>
