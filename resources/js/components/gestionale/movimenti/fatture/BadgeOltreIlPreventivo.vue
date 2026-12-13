<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il badge della spesa ordinaria oltre il preventivo nella pagina di una fattura: in vista l'etichetta corta (decisione 1335), come nell'elenco delle fatture; la cifra la scrive la pagina sotto i badge, e nel suggerimento c'è come si approva. Il suggerimento si apre
 * al passaggio del mouse, con il tasto Tab e al tocco (un altro tocco lo chiude), e chi legge lo schermo lo sente insieme alla cifra.
 */
import { computed, ref } from 'vue';
import { CheckCircle, Stamp } from 'lucide-vue-next';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';

// Gli attributi dati al badge vanno sul pulsante: `TooltipProvider`, che sta in cima, non li passa avanti.
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{
    /** Quanto supera il preventivo, in centesimi; zero quando la fattura non lo dice. */
    importo?: number;
    /** La fattura ha anche una spesa urgente, quella sì da ratificare. */
    conSpesaUrgente?: boolean;
    /** Il rendiconto dell'esercizio è approvato: la spesa è «Approvata con il rendiconto». */
    approvata?: boolean;
    /** Il giorno della delibera del rendiconto («10/02/2027»), se c'è. */
    approvataIl?: string | null;
}>(), { importo: 0, conSpesaUrgente: false, approvata: false, approvataIl: null });

const { euro } = useCurrencyFormatter();
const aperto = ref(false);
const etichetta = computed(() => (props.approvata ? 'Approvata con il rendiconto' : 'Oltre il preventivo'));
const etichettaLetta = computed(() => (props.importo > 0 ? `${euro(props.importo)} oltre il preventivo` : etichetta.value));
const spiegazione = computed(() => (props.approvata
    ? `${props.conSpesaUrgente ? 'La parte ordinaria della fattura' : 'La spesa ordinaria oltre il preventivo'} è approvata con il rendiconto${props.approvataIl ? ` il ${props.approvataIl}` : ''}.`
    : props.conSpesaUrgente
    ? 'È la parte ordinaria della fattura: si approva con il rendiconto. Da ratificare in assemblea è solo la spesa urgente.'
    : 'Spesa ordinaria: si approva con il rendiconto, senza la ratifica dell\'assemblea.'));
</script>

<template>
    <TooltipProvider :delay-duration="0">
        <Tooltip v-model:open="aperto" disable-closing-trigger>
            <TooltipTrigger as-child>
                <button
                    v-bind="$attrs"
                    type="button"
                    class="inline-flex cursor-help items-center gap-1.5 rounded-md border px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider shadow-sm focus:outline-none focus-visible:ring-2"
                    :class="approvata
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700 focus-visible:ring-emerald-400 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'
                        : 'border-sky-200 bg-sky-50 text-sky-700 focus-visible:ring-sky-400 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300'"
                    :aria-label="`${etichettaLetta}. ${spiegazione}`"
                    @click.prevent="aperto = !aperto"
                >
                    <CheckCircle v-if="approvata" class="h-3.5 w-3.5" aria-hidden="true" />
                    <Stamp v-else class="h-3.5 w-3.5" aria-hidden="true" />
                    {{ etichetta }}
                </button>
            </TooltipTrigger>
            <TooltipContent class="max-w-72 text-xs leading-snug" data-testid="suggerimento-oltre-il-preventivo"><p>{{ spiegazione }}</p></TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
