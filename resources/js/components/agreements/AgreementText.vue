<script setup lang="ts">
/** Title, draft notice, version and text of an agreement (D-102). */
defineProps<{
    agreement: {
        title: string;
        version: number;
        draft: string | null;
        html: string;
    };
}>();
</script>

<template>
    <div class="space-y-4">
        <div class="space-y-2">
            <h1 class="text-xl font-semibold">{{ agreement.title }}</h1>
            <p class="text-xs text-muted-foreground">
                {{ $t('agreements.version', { version: agreement.version }) }}
            </p>
            <p
                v-if="agreement.draft"
                class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                data-test="agreement-draft"
            >
                {{ agreement.draft }}
            </p>
        </div>
        <!-- Markdown from the repository, rendered without HTML input. -->
        <!-- eslint-disable-next-line vue/no-v-html -->
        <div class="prose-document" v-html="agreement.html" />
    </div>
</template>
