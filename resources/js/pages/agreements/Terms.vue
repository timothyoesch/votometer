<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import AgreementText from '@/components/agreements/AgreementText.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/composables/useFormat';
import { home, login, logout } from '@/routes';
import { accept } from '@/routes/terms';

defineProps<{
    agreement: {
        title: string;
        version: number;
        draft: string | null;
        html: string;
    };
    signedIn: boolean;
    acceptedAt: string | null;
    newVersion: boolean;
}>();
</script>

<template>
    <Head :title="agreement.title" />

    <div class="min-h-svh bg-background">
        <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-6 md:py-10">
            <Link :href="home()" class="flex items-center gap-2 font-medium">
                <AppLogoIcon class="size-7 fill-current" />
                Votometer
            </Link>

            <p
                v-if="signedIn && !acceptedAt"
                class="text-sm text-muted-foreground"
            >
                {{
                    newVersion
                        ? $t('agreements.newVersion')
                        : $t('agreements.terms.intro')
                }}
            </p>

            <AgreementText :agreement="agreement" />

            <p
                v-if="acceptedAt"
                class="text-sm text-muted-foreground"
                data-test="terms-accepted"
            >
                {{
                    $t('agreements.acceptedAt', {
                        date: formatDate(acceptedAt),
                    })
                }}
            </p>

            <Form
                v-else-if="signedIn"
                v-bind="accept.form()"
                class="flex flex-col gap-3 border-t pt-6 sm:flex-row sm:items-center"
                v-slot="{ errors, processing }"
            >
                <input
                    type="hidden"
                    name="version"
                    :value="agreement.version"
                />
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="accept-terms"
                >
                    {{ $t('agreements.terms.accept') }}
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="logout()" method="post" as="button">
                        {{ $t('agreements.terms.decline') }}
                    </Link>
                </Button>
                <InputError :message="errors.version" />
            </Form>

            <div v-else class="border-t pt-6">
                <Button variant="secondary" as-child>
                    <Link :href="login()">{{
                        $t('agreements.terms.toLogin')
                    }}</Link>
                </Button>
            </div>
        </div>
    </div>
</template>
