<script setup lang="ts">
import { Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { formatDate } from '@/composables/useFormat';
import { t } from '@/i18n';
import { show as showVote } from '@/routes/workspaces/affairs/votes';
import { index } from '@/routes/workspaces/conversations';

type Entscheid = {
    id: string;
    title: string;
    council: string;
    plannedDate: string | null;
    affair: { id: string; title: string; shortNumber: string | null };
    stance: string;
    firm: boolean;
};

/**
 * «Meine Gespräche» (D-108): the members I am Pat*in of, most urgent first:
 * an Entscheid soon and a Haltung that isn't firm.
 */
defineProps<{
    people: {
        id: number;
        name: string;
        portrait: string | null;
        canton: string | null;
        council: string | null;
        parlGroup: { abbreviation: string; color: string } | null;
        entscheide: Entscheid[];
        lastContact: string | null;
        nextDate: string | null;
        urgentDate: string | null;
        openTasks: number;
        personUrl: string;
    }[];
    stances: Record<string, string>;
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
setLayoutProps({
    breadcrumbs: [{ title: t('nav.conversations'), href: index(slug.value) }],
});
</script>

<template>
    <Head :title="t('nav.conversations')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-4 p-4 md:p-6">
        <Heading
            :title="$t('nav.conversations')"
            :description="$t('conversations.help')"
        />

        <p v-if="people.length === 0" class="text-sm text-muted-foreground">
            {{ $t('conversations.empty') }}
        </p>

        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="person in people"
                :key="person.id"
                class="grid gap-3 p-4 md:grid-cols-[16rem_1fr]"
                data-test="conversation"
            >
                <div class="flex items-start gap-3">
                    <img
                        v-if="person.portrait"
                        :src="person.portrait"
                        alt=""
                        loading="lazy"
                        class="size-10 rounded-full object-cover"
                    />
                    <div class="min-w-0">
                        <Link
                            :href="person.personUrl"
                            class="font-medium hover:underline"
                            >{{ person.name }}</Link
                        >
                        <p class="text-xs text-muted-foreground">
                            <span
                                v-if="person.parlGroup"
                                class="mr-1 inline-block size-2 rounded-full"
                                :style="{
                                    backgroundColor: person.parlGroup.color,
                                }"
                            />{{ person.parlGroup?.abbreviation ?? '–' }} ·
                            {{ person.canton ?? '–' }} ·
                            {{ person.council ?? '–' }}
                        </p>
                        <dl class="mt-2 grid gap-0.5 text-xs">
                            <div>
                                <dt class="inline text-muted-foreground">
                                    {{ $t('conversations.lastContact') }}:
                                </dt>
                                <dd class="inline" data-test="last-contact">
                                    {{
                                        person.lastContact
                                            ? formatDate(person.lastContact)
                                            : $t('conversations.never')
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="inline text-muted-foreground">
                                    {{ $t('conversations.nextDate') }}:
                                </dt>
                                <dd class="inline">
                                    {{
                                        person.nextDate
                                            ? formatDate(person.nextDate)
                                            : '–'
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="inline text-muted-foreground">
                                    {{ $t('conversations.openTasks') }}:
                                </dt>
                                <dd class="inline" data-test="open-tasks">
                                    {{ person.openTasks }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>
                <ul class="space-y-1 text-sm">
                    <li
                        v-if="person.entscheide.length === 0"
                        class="text-muted-foreground"
                    >
                        {{ $t('conversations.noOpen') }}
                    </li>
                    <li
                        v-for="e in person.entscheide"
                        :key="e.id"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="
                                e.firm
                                    ? 'bg-muted'
                                    : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'
                            "
                            data-test="conversation-stance"
                            >{{ stances[e.stance] ?? e.stance }}</span
                        >
                        <Link
                            :href="
                                showVote({
                                    workspace: slug,
                                    affair: e.affair.id,
                                    vote: e.id,
                                })
                            "
                            class="min-w-0 flex-1 hover:underline"
                        >
                            <span
                                v-if="e.affair.shortNumber"
                                class="font-mono text-muted-foreground"
                                >{{ e.affair.shortNumber }}</span
                            >
                            {{ e.council }} – {{ e.title }}
                        </Link>
                        <span class="text-xs text-muted-foreground">{{
                            e.plannedDate ? formatDate(e.plannedDate) : '–'
                        }}</span>
                    </li>
                </ul>
            </li>
        </ul>
    </div>
</template>
