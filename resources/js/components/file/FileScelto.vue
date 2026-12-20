<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un file scelto e non ancora salvato, in un riquadro (decisione 1461 (4), sulla forma di Attachment di shadcn-vue): l'icona del tipo o la miniatura
 * della foto, il nome tagliato con «…», «PDF · 245 KB» e la X che lo toglie, con il nome del file per chi non vede.
 *
 * La miniatura è un URL dell'oggetto: si libera quando il file cambia e quando il riquadro sparisce, cioè quando il file si toglie.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { File as IconaFile, FileImage, FileSpreadsheet, FileText, X } from 'lucide-vue-next';
import { descrizioneDelFile, eUnaFoto, eUnFoglio, estensioneDelFile } from '@/lib/file/descrizioneDelFile';

const props = withDefaults(
    defineProps<{
        file: File;
        disabilitato?: boolean;
        /** Il verbo della X, davanti al nome del file nel nome per chi non vede: «Togli Preventivo.pdf». */
        togli?: string;
        /** Il `data-azione` della X, per le pagine che lo hanno già. */
        azione?: string;
        /** Una frase dopo la dimensione, per esempio «prende il posto del file attuale quando salvi». */
        dettaglio?: string;
    }>(),
    { disabilitato: false, togli: 'Togli', azione: 'togli-file', dettaglio: undefined },
);

defineEmits<{ (e: 'togli'): void }>();

const anteprima = ref<string | null>(null);

function liberaAnteprima(): void {
    if (anteprima.value && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') URL.revokeObjectURL(anteprima.value);
    anteprima.value = null;
}

watch(
    () => props.file,
    (file) => {
        liberaAnteprima();
        if (file && eUnaFoto(file) && typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
            anteprima.value = URL.createObjectURL(file);
        }
    },
    { immediate: true },
);

onBeforeUnmount(liberaAnteprima);

const icona = computed(() => {
    if (eUnaFoto(props.file)) return FileImage;
    if (eUnFoglio(props.file)) return FileSpreadsheet;
    if (['pdf', 'doc', 'docx', 'odt', 'txt', 'rtf'].includes(estensioneDelFile(props.file))) return FileText;

    return IconaFile;
});

const descrizione = computed(() => descrizioneDelFile(props.file));
</script>

<template>
    <div data-file-scelto class="flex min-w-0 items-center gap-3 rounded-lg border border-border bg-card p-2 pr-2.5 shadow-2xs">
        <div class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-md bg-muted text-muted-foreground" aria-hidden="true">
            <img v-if="anteprima" :src="anteprima" alt="" data-miniatura class="size-full object-cover" />
            <component :is="icona" v-else class="size-5" />
        </div>
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-foreground" :title="file.name">{{ file.name }}</p>
            <p class="text-xs text-muted-foreground tabular-nums">
                {{ descrizione }}<template v-if="dettaglio"> · {{ dettaglio }}</template>
            </p>
        </div>
        <button
            type="button"
            :data-azione="azione"
            :aria-label="`${togli} ${file.name}`"
            :title="togli"
            :disabled="disabilitato"
            class="inline-flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-50 pointer-coarse:size-10"
            @click.prevent="$emit('togli')"
        >
            <X class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
