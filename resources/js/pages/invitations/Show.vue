<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/i18n';
import { login, logout } from '@/routes';
import { accept, register } from '@/routes/invitations';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: t('invitations.title'),
        description: '',
    },
});

defineProps<{
    status:
        | 'invalid'
        | 'accept'
        | 'verify_first'
        | 'wrong_account'
        | 'login'
        | 'register';
    token: string;
    invitation?: {
        workspace: string;
        invitedBy: string | null;
        role: string;
        email: string;
    };
    /** The copied link (D-092): a new account's address isn't confirmed. */
    viaCopyLink?: boolean;
    passwordRules?: string;
}>();
</script>

<template>
    <Head :title="$t('invitations.pageTitle')" />

    <div
        v-if="status === 'invalid' || !invitation"
        class="space-y-2 text-center"
    >
        <h2 class="font-medium">{{ $t('invitations.invalid.title') }}</h2>
        <p class="text-sm text-muted-foreground">
            {{ $t('invitations.invalid.description') }}
        </p>
    </div>

    <div v-else class="flex flex-col gap-6">
        <div class="space-y-1 text-center">
            <p>
                {{
                    invitation.invitedBy
                        ? $t('invitations.intro', {
                              inviter: invitation.invitedBy,
                              workspace: invitation.workspace,
                          })
                        : $t('invitations.introAnonymous', {
                              workspace: invitation.workspace,
                          })
                }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ $t('invitations.role', { role: invitation.role }) }}
            </p>
        </div>

        <Form
            v-if="status === 'accept'"
            v-bind="accept.form(token)"
            class="grid gap-2"
            v-slot="{ errors, processing }"
        >
            <InputError :message="errors.invitation" />
            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="accept-invitation"
            >
                <Spinner v-if="processing" />
                {{ $t('invitations.accept.submit') }}
            </Button>
        </Form>

        <div
            v-else-if="status === 'verify_first'"
            class="space-y-4 text-center"
            data-test="verify-first"
        >
            <p class="text-sm text-muted-foreground">
                {{ $t('invitations.verifyFirst.description') }}
            </p>
            <Button variant="outline" as-child class="w-full">
                <Link :href="send()" as="button">
                    {{ $t('invitations.verifyFirst.resend') }}
                </Link>
            </Button>
        </div>

        <div
            v-else-if="status === 'wrong_account'"
            class="space-y-4 text-center"
        >
            <p class="text-sm text-muted-foreground">
                {{
                    $t('invitations.wrongAccount.description', {
                        email: invitation.email,
                    })
                }}
            </p>
            <Button variant="outline" as-child class="w-full">
                <Link :href="logout()" as="button">
                    {{ $t('invitations.wrongAccount.logout') }}
                </Link>
            </Button>
        </div>

        <div v-else-if="status === 'login'" class="space-y-4 text-center">
            <p class="text-sm text-muted-foreground">
                {{
                    $t('invitations.login.description', {
                        email: invitation.email,
                    })
                }}
            </p>
            <Button as-child class="w-full">
                <Link :href="login()">{{ $t('common.logIn') }}</Link>
            </Button>
        </div>

        <Form
            v-else-if="status === 'register'"
            v-bind="register.form(token)"
            :reset-on-error="['password', 'password_confirmation']"
            class="grid gap-6"
            v-slot="{ errors, processing }"
        >
            <p class="text-center text-sm text-muted-foreground">
                {{
                    $t('invitations.register.description', {
                        email: invitation.email,
                    })
                }}
                <template v-if="viaCopyLink">
                    {{ $t('invitations.register.copiedLink') }}</template
                >
            </p>

            <div class="grid gap-2">
                <Label for="name">{{ $t('fields.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    autofocus
                    autocomplete="name"
                    :placeholder="$t('fields.fullName')"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ $t('fields.email') }}</Label>
                <Input
                    id="email"
                    type="email"
                    :default-value="invitation.email"
                    readonly
                    autocomplete="username"
                />
            </div>

            <div class="grid gap-2">
                <Label for="password">{{ $t('fields.password') }}</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    :placeholder="$t('fields.password')"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">{{
                    $t('fields.confirmPassword')
                }}</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    :placeholder="$t('fields.confirmPassword')"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="register-via-invitation"
            >
                <Spinner v-if="processing" />
                {{ $t('invitations.register.submit') }}
            </Button>
        </Form>
    </div>
</template>
