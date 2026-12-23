<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

defineProps<{
    title: string;
    description?: string;
    confirmLabel: string;
    processing?: boolean;
}>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ confirm: [] }>();

// Confirming always closes the dialog. The handler runs first, so it still
// sees what it was asked about; callers that reset that state on close get
// it reset here too.
const confirm = () => {
    emit('confirm');
    open.value = false;
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader class="space-y-3">
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription v-if="description">{{
                    description
                }}</DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">{{
                        $t('common.cancel')
                    }}</Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    :disabled="processing"
                    data-test="confirm"
                    @click="confirm"
                >
                    {{ confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
