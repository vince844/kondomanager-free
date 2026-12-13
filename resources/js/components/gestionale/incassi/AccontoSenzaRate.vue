<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il riquadro di «Nuovo incasso» quando chi versa non ha nessuna rata nella gestione (decisione 1311, Coda 1042, bozza 6 A): «Bianchi non ha rate da
 * pagare», il debito dei saldi che nessun piano chiede ancora, e la gestione dell'acconto, da scegliere solo se le possibili sono più d'una.
 *
 * Coda 1078 (bozza 7): se la persona non ha quote nella gestione dell'acconto (`senzaQuote`), il titolo lo dice («Paola Galli non ha quote nella gestione
 * Cortile»), accanto ad «Acconto» c'è il segno grigio «Senza quote», e la frase dice che il versamento resta lì e che poi si sposta o si rimborsa. Con le
 * quote il riquadro è quello di prima.
 */
import { computed } from 'vue';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { fraseDelRiquadro, fraseDelRiquadroSenzaQuote, titoloSenzaQuote, type DebitoNeiSaldi, type GestioneDellAcconto } from '@/lib/gestionale/incassi/acconto';

const props = defineProps<{
    nome: string;
    gestione: GestioneDellAcconto;
    scelte: GestioneDellAcconto[];
    debito: DebitoNeiSaldi | null;
    euro: (centesimi: number) => string;
    /** La persona non ha quote nella gestione dell'acconto. */
    senzaQuote?: boolean;
}>();
const emit = defineEmits<{ (e: 'scegli', id: number): void }>();

const frase = computed(() => (props.senzaQuote ? fraseDelRiquadroSenzaQuote(props.gestione.nome) : fraseDelRiquadro(props.gestione.nome, props.debito, props.euro)));
const titolo = computed(() => (props.senzaQuote ? titoloSenzaQuote(props.nome, props.gestione.nome) : `${props.nome} non ha rate da pagare`));
</script>

<template>
    <div data-testid="acconto-senza-rate" class="m-4 grid gap-1.5 rounded-lg border border-slate-300 p-3 dark:border-slate-600">
        <div class="flex items-center justify-between gap-2">
            <span data-testid="titolo-acconto" class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ titolo }}</span>
            <span class="flex shrink-0 items-center gap-1.5">
                <span v-if="senzaQuote" data-testid="badge-senza-quote" class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-200">Senza quote</span>
                <span data-testid="badge-acconto" class="rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">Acconto</span>
            </span>
        </div>
        <p data-testid="frase-acconto" class="text-xs leading-snug text-slate-600 dark:text-slate-300">{{ frase }}</p>
        <div v-if="scelte.length > 1" data-testid="scelta-gestione-acconto" class="mt-1 flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
            <span class="shrink-0">Gestione</span>
            <v-select
                :options="scelte"
                :model-value="gestione.id"
                label="nome"
                :reduce="(g: GestioneDellAcconto) => g.id"
                :clearable="false"
                class="w-full max-w-xs bg-white text-sm dark:bg-slate-900"
                @update:model-value="(id: number) => emit('scegli', id)"
            />
        </div>
    </div>
</template>
