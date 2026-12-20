<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { Extension } from '@tiptap/core';
import Bold from '@tiptap/extension-bold';
import Document from '@tiptap/extension-document';
import HardBreak from '@tiptap/extension-hard-break';
import Heading from '@tiptap/extension-heading';
import Italic from '@tiptap/extension-italic';
import { BulletList, ListItem, OrderedList } from '@tiptap/extension-list';
import Paragraph from '@tiptap/extension-paragraph';
import Text from '@tiptap/extension-text';
import Underline from '@tiptap/extension-underline';
import { UndoRedo } from '@tiptap/extensions';
import { Plugin } from '@tiptap/pm/state';
import { Editor, EditorContent } from '@tiptap/vue-3';
import BarraDellEditor from '@/components/assemblee/verbale/BarraDellEditor.vue';
import { TESTO_DEL_VERBALE } from '@/components/assemblee/verbale/stili';
import { ripulisciIncollato } from '@/lib/assemblee/verbale/editor';
import { LIVELLO_DEL_TITOLO } from '@/lib/assemblee/verbale/struttura';
import { preparaContenutoPerEditor } from '@/lib/testoFormattato';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        id?: string;
        placeholder?: string;
        etichetta?: string;
        errore?: boolean;
    }>(),
    {
        id: 'description',
        placeholder: 'Descrivi il problema, dove si trova (scala, piano, interno o box) e gli eventuali interventi già avviati…',
        etichetta: 'Descrizione',
        errore: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', valore: string): void;
    (e: 'focus'): void;
}>();

const IncollaPulito = Extension.create({
    name: 'incollaPulito',
    addProseMirrorPlugins() {
        return [new Plugin({ props: { transformPastedHTML: (html: string) => ripulisciIncollato(html) } })];
    },
});

const testoCorrente = ref('');
const numeroCaratteri = computed(() => testoCorrente.value.length);
const vuoto = computed(() => testoCorrente.value.length === 0);

const editor = shallowRef<Editor>(
    new Editor({
        extensions: [
            Document,
            Paragraph,
            Text,
            HardBreak,
            Bold,
            Italic,
            Underline,
            Heading.configure({ levels: [LIVELLO_DEL_TITOLO] }),
            BulletList,
            OrderedList,
            ListItem,
            UndoRedo,
            IncollaPulito,
        ],
        content: preparaContenutoPerEditor(props.modelValue),
        editorProps: {
            attributes: {
                id: props.id,
                'aria-label': props.etichetta,
                'aria-multiline': 'true',
                role: 'textbox',
                class: `${TESTO_DEL_VERBALE} min-h-[220px] px-3.5 py-3 outline-none`,
            },
        },
        onFocus: () => {
            emit('focus');
        },
        onUpdate: ({ editor: e }) => {
            const testo = e.getText().trim();
            testoCorrente.value = testo;
            emit('update:modelValue', testo === '' ? '' : e.getHTML());
        },
    }),
);

testoCorrente.value = editor.value.getText().trim();

watch(
    () => props.modelValue,
    (nuovo) => {
        const e = editor.value;
        const corrente = e.getText().trim() === '' ? '' : e.getHTML();
        if (nuovo === corrente) {
            return;
        }
        e.commands.setContent(preparaContenutoPerEditor(nuovo), { emitUpdate: false });
        testoCorrente.value = e.getText().trim();
    },
);

onBeforeUnmount(() => editor.value.destroy());

defineExpose({ editor });
</script>

<template>
    <div
        data-testid="editor-testo-semplice"
        class="overflow-hidden rounded-lg border bg-card transition-colors focus-within:border-foreground"
        :class="errore ? 'border-red-500 dark:border-red-400' : 'border-border'"
    >
        <div class="bg-slate-50/70 dark:bg-zinc-900/50">
            <BarraDellEditor :editor="editor" />
        </div>

        <div class="relative">
            <p
                v-if="vuoto"
                class="pointer-events-none absolute top-3 right-3.5 left-3.5 text-sm leading-relaxed text-muted-foreground select-none"
            >
                {{ placeholder }}
            </p>
            <EditorContent :editor="editor" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 bg-slate-50/70 px-3 py-1.5 text-xs text-muted-foreground dark:bg-zinc-900/50">
            <span>Seleziona del testo per formattarlo con grassetto, elenchi o titoli.</span>
            <span class="tabular-nums">
                {{ numeroCaratteri }} {{ numeroCaratteri === 1 ? 'carattere' : 'caratteri' }}
            </span>
        </div>
    </div>
</template>
