<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import AgreementText from '@/components/agreements/AgreementText.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/composables/useFormat';
import { t } from '@/i18n';
import { HttpError, postJson } from '@/lib/http';
import { check, show, store } from '@/routes/committee-agreement';
import { edit as security } from '@/routes/security';

const props = defineProps<{
    agreement: {
        title: string;
        version: number;
        draft: string | null;
        html: string;
        statements: string[];
        questions: { question: string; options: string[] }[];
    };
    acceptedAt: string | null;
    newVersion: boolean;
    twoFactor: boolean;
}>();

setLayoutProps({
    breadcrumbs: [{ title: props.agreement.title, href: show() }],
});

// Already confirmed: show it, and let people go through it again.
const rereading = ref(false);
const confirmed = computed(() => props.acceptedAt !== null && !rereading.value);

// Step 1: every statement on its own.
const statements = reactive(props.agreement.statements.map(() => false));
const allStatements = computed(() => statements.every(Boolean));

// Step 2: the cases, one after the other. A wrong answer shows the
// explanation and the question again (D-102).
const current = ref(0);
const selected = ref<number | null>(null);
const feedback = ref<{ correct: boolean; explanation: string } | null>(null);
const answers = ref<number[]>([]);
const checking = ref(false);
const done = computed(
    () => answers.value.length === props.agreement.questions.length,
);
const question = computed(() => props.agreement.questions[current.value]);

const checkAnswer = async () => {
    if (selected.value === null) return;
    checking.value = true;
    try {
        feedback.value = await postJson<{
            correct: boolean;
            explanation: string;
        }>(check().url, { case: current.value, answer: selected.value });
    } catch (error) {
        toast.error(
            error instanceof HttpError
                ? error.message
                : t('agreements.committee.checkFailed'),
        );
    } finally {
        checking.value = false;
    }
};

const retry = () => {
    selected.value = null;
    feedback.value = null;
};

const next = () => {
    if (selected.value === null) return;
    answers.value.push(selected.value);
    selected.value = null;
    feedback.value = null;
    if (!done.value) current.value++;
};

const errors = ref<Record<string, string>>({});
const submitting = ref(false);
const submit = () =>
    router.post(
        store().url,
        {
            version: props.agreement.version,
            statements: [...statements],
            answers: answers.value,
        },
        {
            onStart: () => (submitting.value = true),
            onFinish: () => (submitting.value = false),
            onError: (e) => (errors.value = e),
            onSuccess: () => (rereading.value = false),
        },
    );

const restart = () => {
    statements.fill(false);
    answers.value = [];
    current.value = 0;
    retry();
    rereading.value = true;
};
</script>

<template>
    <Head :title="agreement.title" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-8 p-4 md:p-6">
        <p
            v-if="newVersion && !acceptedAt"
            class="text-sm font-medium"
            data-test="new-version"
        >
            {{ $t('agreements.newVersion') }}
        </p>

        <AgreementText :agreement="agreement" />

        <section v-if="confirmed" class="space-y-4 border-t pt-6">
            <p class="text-sm" data-test="agreement-accepted">
                {{
                    $t('agreements.acceptedAt', {
                        date: formatDate(acceptedAt!),
                    })
                }}
            </p>
            <div
                v-if="!twoFactor"
                class="space-y-2 rounded-md border p-3 text-sm"
                data-test="two-factor-missing"
            >
                <p>{{ $t('agreements.committee.twoFactorMissing') }}</p>
                <Button size="sm" variant="secondary" as-child>
                    <Link :href="security()">{{
                        $t('agreements.committee.setUpTwoFactor')
                    }}</Link>
                </Button>
            </div>
            <Button variant="ghost" size="sm" @click="restart">
                {{ $t('agreements.committee.reread') }}
            </Button>
        </section>

        <template v-else>
            <section class="space-y-3 border-t pt-6">
                <h2 class="font-medium">
                    {{ $t('agreements.committee.statements') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ $t('agreements.committee.statementsHelp') }}
                </p>
                <ul class="space-y-3">
                    <li v-for="(statement, i) in agreement.statements" :key="i">
                        <label class="flex items-start gap-3 text-sm">
                            <input
                                v-model="statements[i]"
                                type="checkbox"
                                class="mt-0.5 size-4 shrink-0"
                                :data-test="`statement-${i}`"
                            />
                            <span>{{ statement }}</span>
                        </label>
                    </li>
                </ul>
                <InputError
                    :message="errors['statements.0'] ?? errors.statements"
                />
            </section>

            <section class="space-y-3 border-t pt-6" data-test="cases">
                <h2 class="font-medium">
                    {{ $t('agreements.committee.cases') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        allStatements
                            ? $t('agreements.committee.casesHelp')
                            : $t('agreements.committee.confirmFirst')
                    }}
                </p>

                <p
                    v-if="done"
                    class="text-sm font-medium"
                    data-test="cases-done"
                >
                    {{ $t('agreements.committee.done') }}
                </p>

                <fieldset
                    v-else-if="allStatements && question"
                    class="space-y-3 rounded-lg border p-4"
                    :data-test="`case-${current}`"
                >
                    <legend class="px-1 text-xs text-muted-foreground">
                        {{
                            $t('agreements.committee.case', {
                                number: current + 1,
                                total: agreement.questions.length,
                            })
                        }}
                    </legend>
                    <p class="text-sm font-medium">{{ question.question }}</p>
                    <label
                        v-for="(option, i) in question.options"
                        :key="i"
                        class="flex items-start gap-3 text-sm"
                    >
                        <input
                            v-model="selected"
                            type="radio"
                            class="mt-0.5 size-4 shrink-0"
                            :name="`case-${current}`"
                            :value="i"
                            :disabled="feedback !== null"
                            :data-test="`option-${i}`"
                        />
                        <span>{{ option }}</span>
                    </label>

                    <div
                        v-if="feedback"
                        class="space-y-1 rounded-md p-3 text-sm"
                        :class="
                            feedback.correct
                                ? 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
                                : 'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-200'
                        "
                        data-test="feedback"
                    >
                        <p class="font-medium">
                            {{
                                feedback.correct
                                    ? $t('agreements.committee.correct')
                                    : $t('agreements.committee.wrong')
                            }}
                        </p>
                        <p>{{ feedback.explanation }}</p>
                    </div>

                    <Button
                        v-if="!feedback"
                        size="sm"
                        :disabled="selected === null || checking"
                        data-test="check-answer"
                        @click="checkAnswer"
                    >
                        {{ $t('agreements.committee.check') }}
                    </Button>
                    <Button
                        v-else-if="feedback.correct"
                        size="sm"
                        data-test="next-case"
                        @click="next"
                    >
                        {{ $t('agreements.committee.next') }}
                    </Button>
                    <Button
                        v-else
                        size="sm"
                        variant="secondary"
                        data-test="retry"
                        @click="retry"
                    >
                        {{ $t('agreements.committee.retry') }}
                    </Button>
                </fieldset>
                <InputError :message="errors.answers ?? errors.version" />
            </section>

            <div class="border-t pt-6">
                <Button
                    :disabled="!allStatements || !done || submitting"
                    data-test="accept-agreement"
                    @click="submit"
                >
                    {{ $t('agreements.committee.submit') }}
                </Button>
            </div>
        </template>
    </div>
</template>
