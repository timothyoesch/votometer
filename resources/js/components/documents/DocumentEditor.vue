<script setup lang="ts">
import {
    Bold,
    Columns3,
    Heading1,
    Heading2,
    Heading3,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
    Rows3,
    Strikethrough,
    Table as TableIcon,
    Trash2,
} from '@lucide/vue';
import {
    Table,
    TableCell,
    TableHeader,
    TableRow,
} from '@tiptap/extension-table';
import Placeholder from '@tiptap/extension-placeholder';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import type { Component } from 'vue';
import { onBeforeUnmount } from 'vue';

/**
 * Editor for text documents (D-098): the comment formatting plus headings
 * (three levels), tables and links. No mentions: a document notifies nobody.
 * Only what TiptapRenderer accepts in document mode.
 */
const props = defineProps<{
    initial: Record<string, unknown>;
    placeholder?: string;
}>();
const emit = defineEmits<{ save: []; change: [] }>();

const editor = useEditor({
    content: props.initial,
    autofocus: 'end',
    extensions: [
        StarterKit.configure({
            heading: { levels: [1, 2, 3] },
            codeBlock: false,
            horizontalRule: false,
            link: {
                openOnClick: false,
                autolink: true,
                protocols: ['mailto'],
                HTMLAttributes: { rel: 'noopener noreferrer nofollow' },
            },
        }),
        Placeholder.configure({ placeholder: props.placeholder ?? '' }),
        Table.configure({ resizable: false }),
        TableRow,
        TableHeader,
        TableCell,
    ],
    editorProps: {
        attributes: {
            class: 'prose-document document-editor min-h-80 px-4 py-3 outline-none',
            'aria-multiline': 'true',
            role: 'textbox',
            'data-test': 'document-editor',
        },
        handleKeyDown: (_view, event) => {
            // Ctrl/⌘ + S saves.
            if (event.key === 's' && (event.metaKey || event.ctrlKey)) {
                event.preventDefault();
                emit('save');
                return true;
            }
            return false;
        },
    },
    onUpdate: () => emit('change'),
});

onBeforeUnmount(() => editor.value?.destroy());

const chain = () => editor.value!.chain().focus();
const setLink = () => {
    const previous = editor.value?.getAttributes('link').href as
        | string
        | undefined;
    const url = window.prompt('URL', previous ?? 'https://');
    if (url === null) return;
    if (url === '') chain().unsetLink().run();
    else chain().extendMarkRange('link').setLink({ href: url }).run();
};

defineExpose({
    json: () => editor.value?.getJSON() ?? null,
    set: (content: Record<string, unknown>) =>
        editor.value?.commands.setContent(content, { emitUpdate: false }),
});

type Button = {
    icon: Component;
    label: string;
    run: () => unknown;
    active?: [string, Record<string, unknown>?];
};
const groups: Button[][] = [
    [1, 2, 3].map((level) => ({
        icon: [Heading1, Heading2, Heading3][level - 1],
        label: `documents.format.heading${level}`,
        run: () =>
            chain()
                .toggleHeading({ level: level as 1 | 2 | 3 })
                .run(),
        active: ['heading', { level }],
    })),
    [
        {
            icon: Bold,
            label: 'comments.format.bold',
            run: () => chain().toggleBold().run(),
            active: ['bold'],
        },
        {
            icon: Italic,
            label: 'comments.format.italic',
            run: () => chain().toggleItalic().run(),
            active: ['italic'],
        },
        {
            icon: Strikethrough,
            label: 'documents.format.strike',
            run: () => chain().toggleStrike().run(),
            active: ['strike'],
        },
        { icon: Link2, label: 'comments.format.link', run: setLink },
    ],
    [
        {
            icon: List,
            label: 'comments.format.bulletList',
            run: () => chain().toggleBulletList().run(),
            active: ['bulletList'],
        },
        {
            icon: ListOrdered,
            label: 'comments.format.orderedList',
            run: () => chain().toggleOrderedList().run(),
            active: ['orderedList'],
        },
        {
            icon: Quote,
            label: 'comments.format.quote',
            run: () => chain().toggleBlockquote().run(),
            active: ['blockquote'],
        },
        {
            icon: TableIcon,
            label: 'documents.format.table',
            run: () =>
                chain()
                    .insertTable({ rows: 3, cols: 3, withHeaderRow: true })
                    .run(),
        },
    ],
];
// Only inside a table.
const tableButtons: Button[] = [
    {
        icon: Rows3,
        label: 'documents.format.addRow',
        run: () => chain().addRowAfter().run(),
    },
    {
        icon: Columns3,
        label: 'documents.format.addColumn',
        run: () => chain().addColumnAfter().run(),
    },
    {
        icon: Trash2,
        label: 'documents.format.deleteRow',
        run: () => chain().deleteRow().run(),
    },
    {
        icon: Trash2,
        label: 'documents.format.deleteColumn',
        run: () => chain().deleteColumn().run(),
    },
    {
        icon: Trash2,
        label: 'documents.format.deleteTable',
        run: () => chain().deleteTable().run(),
    },
];
</script>

<template>
    <div
        class="rounded-md border border-input bg-transparent focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
    >
        <div
            class="sticky top-0 z-10 flex flex-wrap items-center gap-0.5 border-b bg-background px-1 py-0.5"
            role="toolbar"
        >
            <template v-for="(group, i) in groups" :key="i">
                <span
                    v-if="i > 0"
                    class="mx-1 h-4 w-px bg-border"
                    aria-hidden="true"
                />
                <button
                    v-for="button in group"
                    :key="button.label"
                    type="button"
                    class="rounded p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                    :class="{
                        'bg-accent text-foreground':
                            button.active && editor?.isActive(...button.active),
                    }"
                    :aria-label="$t(button.label)"
                    :title="$t(button.label)"
                    @click="button.run"
                >
                    <component :is="button.icon" class="size-4" />
                </button>
            </template>
            <template v-if="editor?.isActive('table')">
                <span class="mx-1 h-4 w-px bg-border" aria-hidden="true" />
                <button
                    v-for="button in tableButtons"
                    :key="button.label"
                    type="button"
                    class="flex items-center gap-1 rounded px-1.5 py-1 text-xs text-muted-foreground hover:bg-accent hover:text-foreground"
                    :data-test="button.label"
                    @click="button.run"
                >
                    <component :is="button.icon" class="size-3.5" />{{
                        $t(button.label)
                    }}
                </button>
            </template>
        </div>
        <EditorContent :editor="editor" />
    </div>
</template>
