<script setup lang="ts">
import Mention from '@tiptap/extension-mention';
import Placeholder from '@tiptap/extension-placeholder';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, VueRenderer, useEditor } from '@tiptap/vue-3';
import { Bold, Italic, Link2, List, ListOrdered, Quote } from '@lucide/vue';
import { onBeforeUnmount } from 'vue';
import MentionList from '@/components/comments/MentionList.vue';
import type { Mentionable } from '@/types';

/**
 * Comment editor (Tiptap). Only formatting the server renders is enabled
 * (D-055): paragraphs, lists, quotes, bold/italic/underline/strike, code,
 * links and @mentions of workspace members.
 */
const props = defineProps<{
    mentionable: Mentionable[];
    placeholder?: string;
    initial?: Record<string, unknown> | null;
    autofocus?: boolean;
}>();
const emit = defineEmits<{ submit: [] }>();

const editor = useEditor({
    content: props.initial ?? '',
    autofocus: props.autofocus ? 'end' : false,
    extensions: [
        StarterKit.configure({
            heading: false,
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
        Mention.configure({
            HTMLAttributes: { class: 'mention' },
            suggestion: {
                items: ({ query }) =>
                    props.mentionable
                        .filter((m) =>
                            m.name.toLowerCase().includes(query.toLowerCase()),
                        )
                        .slice(0, 8),
                render: () => {
                    let renderer: VueRenderer | null = null;
                    let element: HTMLElement | null = null;

                    const place = (rect: DOMRect | null | undefined) => {
                        if (!element || !rect) return;
                        element.style.left = `${rect.left + window.scrollX}px`;
                        element.style.top = `${rect.bottom + window.scrollY + 4}px`;
                    };

                    return {
                        onStart: (props) => {
                            renderer = new VueRenderer(MentionList, {
                                props,
                                editor: props.editor,
                            });
                            element = document.createElement('div');
                            element.style.position = 'absolute';
                            element.style.zIndex = '100';
                            element.appendChild(renderer.element as Node);
                            document.body.appendChild(element);
                            place(props.clientRect?.());
                        },
                        onUpdate: (props) => {
                            renderer?.updateProps(props);
                            place(props.clientRect?.());
                        },
                        onKeyDown: ({ event }) => {
                            if (event.key === 'Escape') {
                                element?.remove();
                                return true;
                            }
                            return (
                                (
                                    renderer?.ref as {
                                        onKeyDown?: (
                                            e: KeyboardEvent,
                                        ) => boolean;
                                    } | null
                                )?.onKeyDown?.(event) ?? false
                            );
                        },
                        onExit: () => {
                            element?.remove();
                            renderer?.destroy();
                            element = null;
                            renderer = null;
                        },
                    };
                },
            },
        }),
    ],
    editorProps: {
        attributes: {
            class: 'prose-comment min-h-20 px-3 py-2 outline-none',
            'aria-multiline': 'true',
            role: 'textbox',
        },
        handleKeyDown: (_view, event) => {
            // Ctrl/⌘ + Enter sends.
            if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
                emit('submit');
                return true;
            }
            return false;
        },
    },
});

onBeforeUnmount(() => editor.value?.destroy());

const setLink = () => {
    const previous = editor.value?.getAttributes('link').href as
        | string
        | undefined;
    const url = window.prompt('URL', previous ?? 'https://');
    if (url === null) return;
    if (url === '') editor.value?.chain().focus().unsetLink().run();
    else
        editor.value
            ?.chain()
            .focus()
            .extendMarkRange('link')
            .setLink({ href: url })
            .run();
};

defineExpose({
    json: () => editor.value?.getJSON() ?? null,
    isEmpty: () => editor.value?.isEmpty ?? true,
    clear: () => editor.value?.commands.clearContent(),
    focus: () => editor.value?.commands.focus(),
});

const buttons = [
    {
        icon: Bold,
        label: 'comments.format.bold',
        run: () => editor.value?.chain().focus().toggleBold().run(),
        active: 'bold',
    },
    {
        icon: Italic,
        label: 'comments.format.italic',
        run: () => editor.value?.chain().focus().toggleItalic().run(),
        active: 'italic',
    },
    {
        icon: List,
        label: 'comments.format.bulletList',
        run: () => editor.value?.chain().focus().toggleBulletList().run(),
        active: 'bulletList',
    },
    {
        icon: ListOrdered,
        label: 'comments.format.orderedList',
        run: () => editor.value?.chain().focus().toggleOrderedList().run(),
        active: 'orderedList',
    },
    {
        icon: Quote,
        label: 'comments.format.quote',
        run: () => editor.value?.chain().focus().toggleBlockquote().run(),
        active: 'blockquote',
    },
];
</script>

<template>
    <div
        class="rounded-md border border-input bg-transparent focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
    >
        <div class="flex gap-0.5 border-b px-1 py-0.5" role="toolbar">
            <button
                v-for="button in buttons"
                :key="button.label"
                type="button"
                class="rounded p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                :class="{
                    'bg-accent text-foreground': editor?.isActive(
                        button.active,
                    ),
                }"
                :aria-label="$t(button.label)"
                :title="$t(button.label)"
                @click="button.run"
            >
                <component :is="button.icon" class="size-4" />
            </button>
            <button
                type="button"
                class="rounded p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                :aria-label="$t('comments.format.link')"
                :title="$t('comments.format.link')"
                @click="setLink"
            >
                <Link2 class="size-4" />
            </button>
        </div>
        <EditorContent :editor="editor" />
    </div>
</template>
