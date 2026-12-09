<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga vicino alla data della fattura e della nota di credito (decisione 1097): dice in quale esercizio va il documento, quando ce ne sono due in cui
 * si scrive (l'in corso e il terminato), e offre l'altro con un pulsante. La frase la fa `rigaDellEsercizio`; la pagina tiene la scelta e la proposta
 * dalla data. Nella modifica di una fattura che non si sposta (`spostabile` falso: pagamenti o un piano rate) la riga dice che l'esercizio resta quello
 * della fattura e, con il `motivo` del server, che cosa fare prima.
 */
import { computed } from 'vue';
import { CalendarRange } from 'lucide-vue-next';
import { rigaDellEsercizio, type EsercizioDellaFattura } from '@/lib/gestionale/fatture/esercizioDellaFattura';

const props = withDefaults(defineProps<{
    esercizi: EsercizioDellaFattura[];
    esercizioId: number | null | undefined;
    dataDocumento: string | null | undefined;
    competenzaDal?: string | null;
    competenzaAl?: string | null;
    notaDiCredito?: boolean;
    spostabile?: boolean;
    motivo?: string | null;
}>(), { competenzaDal: null, competenzaAl: null, notaDiCredito: false, spostabile: true, motivo: null });

const emit = defineEmits<{ sposta: [esercizioId: number] }>();

const riga = computed(() => rigaDellEsercizio({
    esercizi: props.esercizi,
    esercizioId: props.esercizioId,
    dataDocumento: props.dataDocumento,
    competenzaDal: props.competenzaDal,
    competenzaAl: props.competenzaAl,
    notaDiCredito: props.notaDiCredito,
    spostabile: props.spostabile,
    motivo: props.motivo,
}));
</script>

<template>
    <p v-if="riga" class="flex items-start gap-1.5 text-xs leading-snug text-slate-600 dark:text-slate-300" data-testid="esercizio-della-fattura">
        <CalendarRange class="mt-px size-3.5 shrink-0 text-slate-400" aria-hidden="true" />
        <span>
            {{ riga.frase }}
            <button v-if="riga.verso && riga.pulsante" type="button"
                class="cursor-pointer font-medium text-primary underline underline-offset-2 hover:text-primary/80"
                @click="emit('sposta', riga.verso.id)">{{ riga.pulsante }}</button>
        </span>
    </p>
</template>
