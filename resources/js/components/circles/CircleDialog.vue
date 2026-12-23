<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { matches } from '@/lib/search';
import { store, update } from '@/routes/workspaces/circles';
import type { CircleCommitteeOption, CircleItem } from '@/types';

/**
 * Create or edit a Kreis: its name and its Kommissionen (D-102).
 * Subkommissionen are listed under their main committee; the search
 * matches abbreviation and name.
 */
const props = defineProps<{
    slug: string;
    circle: CircleItem | null;
    committees: CircleCommitteeOption[];
}>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ name: '', committees: [] as number[] });

const query = ref('');

watch(open, (isOpen) => {
    if (!isOpen) return;
    query.value = '';
    form.clearErrors();
    form.name = props.circle?.name ?? '';
    form.committees = props.circle?.committees.map((c) => c.id) ?? [];
});

const hit = (c: { abbreviation: string; name: string }) =>
    matches(`${c.abbreviation} ${c.name}`, query.value);

type Row = CircleCommitteeOption & { child: boolean };

/**
 * Per council: each main committee, then its Subkommissionen. A main
 * committee stays visible while one of its Subkommissionen matches.
 */
const councils = computed(() =>
    (['NR', 'SR'] as const)
        .map((council) => {
            const all = props.committees.filter((c) => c.council === council);
            const ids = new Set(all.map((c) => c.id));
            const childrenOf = (id: number) =>
                all.filter((c) => c.parentId === id);
            const rows: Row[] = [];
            for (const top of all.filter(
                (c) => c.parentId === null || !ids.has(c.parentId),
            )) {
                const children = childrenOf(top.id).filter(hit);
                if (hit(top) || children.length > 0)
                    rows.push({ ...top, child: false });
                for (const child of children)
                    rows.push({ ...child, child: true });
            }
            return { council, rows };
        })
        .filter((group) => group.rows.length > 0),
);

/** Kept in the Kreis, but no longer offered: shown so they can be removed. */
const former = computed(() =>
    (props.circle?.committees ?? []).filter(
        (c) => !props.committees.some((o) => o.id === c.id) && hit(c),
    ),
);

const setAll = (ids: number[], on: boolean) => {
    const rest = form.committees.filter((id) => !ids.includes(id));
    form.committees = on ? [...rest, ...ids] : rest;
};

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };
    if (props.circle) {
        form.patch(
            update({ workspace: props.slug, circle: props.circle.id }).url,
            options,
        );
    } else {
        form.post(store(props.slug).url, options);
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-xl">
            <form class="space-y-5" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{
                        circle ? $t('circles.edit') : $t('circles.new')
                    }}</DialogTitle>
                    <DialogDescription>{{
                        $t('circles.committeesHelp')
                    }}</DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="circle-name">{{ $t('circles.name') }}</Label>
                    <Input
                        id="circle-name"
                        v-model="form.name"
                        required
                        maxlength="100"
                        :placeholder="$t('circles.namePlaceholder')"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-baseline justify-between gap-2">
                        <Label for="circle-committee-search">{{
                            $t('circles.committees')
                        }}</Label>
                        <span
                            class="text-xs text-muted-foreground"
                            data-test="selected-count"
                            >{{
                                $t('circles.selected', {
                                    count: form.committees.length,
                                })
                            }}</span
                        >
                    </div>
                    <Input
                        id="circle-committee-search"
                        v-model="query"
                        type="search"
                        :placeholder="$t('circles.searchCommittees')"
                        data-test="committee-search"
                    />
                    <p
                        v-if="councils.length === 0 && former.length === 0"
                        class="text-sm text-muted-foreground"
                        data-test="no-committee-match"
                    >
                        {{ $t('common.noMatches') }}
                    </p>
                </div>

                <fieldset
                    v-for="group in councils"
                    :key="group.council"
                    class="space-y-2"
                    :data-test="`committees-${group.council}`"
                >
                    <div class="flex items-center justify-between gap-2">
                        <legend class="text-sm font-medium">
                            {{ $t(`circles.council.${group.council}`) }}
                        </legend>
                        <div class="flex gap-1">
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                :data-test="`all-${group.council}`"
                                @click="
                                    setAll(
                                        group.rows.map((c) => c.id),
                                        true,
                                    )
                                "
                            >
                                {{ $t('circles.selectAll') }}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                @click="
                                    setAll(
                                        group.rows.map((c) => c.id),
                                        false,
                                    )
                                "
                            >
                                {{ $t('circles.selectNone') }}
                            </Button>
                        </div>
                    </div>
                    <div class="grid gap-1.5">
                        <label
                            v-for="committee in group.rows"
                            :key="committee.id"
                            class="flex items-start gap-2 text-sm"
                            :class="{ 'ml-6': committee.child }"
                            :title="committee.name"
                        >
                            <input
                                v-model="form.committees"
                                type="checkbox"
                                class="mt-1 size-4"
                                :value="committee.id"
                                :data-test="`committee-${committee.id}`"
                            />
                            <div>
                                <p class="font-mono">
                                    {{ committee.abbreviation }}
                                </p>
                                <p class="mb-1 text-xs text-muted-foreground">
                                    {{ committee.name }}
                                </p>
                            </div>
                        </label>
                    </div>
                </fieldset>
                <fieldset
                    v-if="former.length"
                    class="space-y-2"
                    data-test="former-committees"
                >
                    <legend class="text-sm font-medium">
                        {{ $t('circles.former') }}
                    </legend>
                    <p class="text-xs text-muted-foreground">
                        {{ $t('circles.formerHelp') }}
                    </p>
                    <label
                        v-for="committee in former"
                        :key="committee.id"
                        class="flex items-start gap-2 text-sm"
                    >
                        <input
                            v-model="form.committees"
                            type="checkbox"
                            class="mt-1 size-4"
                            :value="committee.id"
                            :data-test="`committee-${committee.id}`"
                        />
                        <div>
                            <p class="font-mono">
                                {{ committee.abbreviation }}
                            </p>
                            <p class="mb-1 text-xs text-muted-foreground">
                                {{ committee.name }}
                            </p>
                        </div>
                    </label>
                </fieldset>
                <InputError :message="form.errors.committees" />

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="open = false"
                    >
                        {{ $t('common.cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="save-circle"
                    >
                        {{ $t('common.save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
