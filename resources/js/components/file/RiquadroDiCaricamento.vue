<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il riquadro dove si sceglie o si trascina un file (decisioni 1461 (4) e 1462 (2)): l'icona della nuvola, il titolo, una frase, la riga dei formati.
 * Lo usano le pagine dei documenti dello studio («Seleziona un documento») e il campo degli allegati nella forma «zona» («Seleziona i file»).
 *
 * - Tutto il riquadro è l'etichetta del campo file, nascosto alla vista ma non alla tastiera: un clic o un tocco ovunque apre la scelta dei file;
 *   con Tab si arriva al campo, e Invio o Spazio lo aprono. Al focus il riquadro ha il contorno. Il nome per chi non vede è il titolo; la frase, la
 *   riga dei formati e la nota sono la descrizione.
 * - Un file trascinato sopra il riquadro arriva come uno scelto (con un file solo, il primo). Trascinare non riempie il campo: la pagina che vuole il
 *   campo allineato al file trascinato e accettato chiama `allinea()`.
 * - Lo slot sta dentro il riquadro, sotto l'etichetta e fuori da lei (niente pulsanti dentro l'etichetta): è il posto di «Scatta una foto».
 * - `scorriAlPrimoErrore` porta in vista l'etichetta del campo (`label[for]`), che qui è il riquadro.
 */
import { computed, ref, useSlots } from 'vue';
import { CloudUpload } from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        /** L'id del campo file: le pagine lo usano per lo scorrimento al primo errore. */
        id: string;
        titolo: string;
        frase?: string;
        /** La frase dove lo schermo si tocca, quando trascinare non c'entra: «Tocca per scegliere i file.». */
        fraseAlTocco?: string;
        /** La riga dei formati e dei limiti. */
        riga?: string;
        /** Una riga in più, sotto quella dei formati. */
        nota?: string;
        accept?: string;
        multiplo?: boolean;
        disabilitato?: boolean;
        errore?: boolean;
    }>(),
    { frase: undefined, fraseAlTocco: undefined, riga: undefined, nota: undefined, accept: undefined, multiplo: false, disabilitato: false, errore: false },
);

const emit = defineEmits<{
    /** I file scelti dal campo o trascinati sopra il riquadro. */
    (e: 'scegli', file: File[], origine: 'campo' | 'trascinamento'): void;
}>();

const slots = useSlots();
const campo = ref<HTMLInputElement | null>(null);
const trascinando = ref(false);

function alTocco(): boolean {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return false;
    try {
        return Boolean(window.matchMedia('(pointer: coarse)')?.matches);
    } catch {
        return false;
    }
}

const fraseMostrata = computed(() => (props.fraseAlTocco && alTocco() ? props.fraseAlTocco : props.frase));

const idTitolo = `${props.id}-titolo`;
const idFrase = `${props.id}-frase`;
const idRiga = `${props.id}-riga`;
const idNota = `${props.id}-nota`;
const descrittoDa = computed(() =>
    [fraseMostrata.value ? idFrase : null, props.riga ? idRiga : null, props.nota ? idNota : null].filter(Boolean).join(' ') || undefined,
);

function dalCampo(evento: Event): void {
    const bersaglio = evento.target as HTMLInputElement;
    const scelti = Array.from(bersaglio.files ?? []);
    if (scelti.length === 0) return;
    emit('scegli', scelti, 'campo');
    // Con più file il campo si svuota subito: un file tolto dall'elenco si può riscegliere. Con un file solo resta, come prima.
    if (props.multiplo) {
        try {
            bersaglio.value = '';
        } catch {
            // ignora
        }
    }
}

function sopra(): void {
    if (!props.disabilitato) trascinando.value = true;
}

function via(evento: DragEvent): void {
    const verso = evento.relatedTarget as Node | null;
    if (verso && (evento.currentTarget as HTMLElement).contains(verso)) return;
    trascinando.value = false;
}

function lasciato(evento: DragEvent): void {
    trascinando.value = false;
    if (props.disabilitato) return;
    const trascinati = Array.from(evento.dataTransfer?.files ?? []);
    if (trascinati.length === 0) return;
    emit('scegli', props.multiplo ? trascinati : trascinati.slice(0, 1), 'trascinamento');
}

/** Mette nel campo un file trascinato e accettato dalla pagina: trascinare non riempie il campo, e così il campo e la pagina dicono lo stesso file. */
function allinea(file: File): void {
    if (!campo.value || typeof DataTransfer === 'undefined') return;
    try {
        const trasferimento = new DataTransfer();
        trasferimento.items.add(file);
        campo.value.files = trasferimento.files;
    } catch {
        // ignora
    }
}

/** Svuota il campo: la pagina lo chiama quando toglie il file scelto. */
function svuota(): void {
    if (campo.value) campo.value.value = '';
}

/** Apre la scelta dei file. */
function apri(): void {
    if (!props.disabilitato) campo.value?.click();
}

defineExpose({ svuota, apri, allinea, campo });

const classiDelRiquadro = computed(() => {
    if (props.errore) return 'border-red-500 bg-muted/35 dark:border-red-400';
    if (trascinando.value) return 'border-foreground bg-muted';
    if (props.disabilitato) return 'border-border bg-muted/35 opacity-60';

    return 'border-border bg-muted/35 hover:border-foreground/70 hover:bg-muted/60';
});
</script>

<template>
    <div
        data-riquadro-caricamento
        :data-trascinando="trascinando ? '' : undefined"
        :aria-disabled="disabilitato ? 'true' : undefined"
        class="rounded-[10px] border transition-colors has-[input:focus-visible]:border-ring has-[input:focus-visible]:ring-[3px] has-[input:focus-visible]:ring-ring/50"
        :class="classiDelRiquadro"
        @dragover.prevent="sopra"
        @dragenter.prevent="sopra"
        @dragleave="via"
        @drop.prevent="lasciato"
    >
        <label
            :for="id"
            data-area-file
            class="flex flex-col items-center justify-center gap-2 px-4 pt-6 text-center"
            :class="[disabilitato ? 'cursor-not-allowed' : 'cursor-pointer', slots.default ? 'pb-3' : 'pb-6']"
        >
            <span class="flex size-10 items-center justify-center rounded-[10px] border border-border bg-card text-foreground shadow-2xs" aria-hidden="true">
                <CloudUpload class="size-5" />
            </span>
            <span :id="idTitolo" data-titolo class="text-[13.5px] font-semibold text-foreground">{{ titolo }}</span>
            <span v-if="fraseMostrata" :id="idFrase" data-frase class="max-w-md text-[12.5px] text-muted-foreground">{{ fraseMostrata }}</span>
            <span v-if="riga" :id="idRiga" data-riga-formati class="max-w-lg text-xs font-medium text-muted-foreground tabular-nums">{{ riga }}</span>
            <span v-if="nota" :id="idNota" data-nota class="max-w-lg text-xs text-muted-foreground">{{ nota }}</span>
            <input
                :id="id"
                ref="campo"
                type="file"
                class="sr-only"
                :accept="accept"
                :multiple="multiplo"
                :disabled="disabilitato"
                :aria-labelledby="idTitolo"
                :aria-describedby="descrittoDa"
                @change="dalCampo"
            />
        </label>
        <div v-if="slots.default" data-sotto-al-riquadro class="flex flex-wrap justify-center gap-2 px-4 pb-5">
            <slot />
        </div>
    </div>
</template>
