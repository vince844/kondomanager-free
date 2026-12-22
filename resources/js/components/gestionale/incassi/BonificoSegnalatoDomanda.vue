<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Sala ha segnalato un bonifico di € 427,25 il 10/10/2026: è questo?» (1.13.0-beta.6, Coda 1244, decisione 1719), in «Registra incasso». La risposta già
 * scelta la decide la pagina (`bonificoProposto`); qui si mostra e si cambia con un clic.
 */
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giornoItaliano } from '@/lib/giorno';
import type { BonificoSegnalato, RispostaBonifico } from '@/lib/gestionale/incassi/bonificiSegnalati';

const props = defineProps<{ bonifici: BonificoSegnalato[]; nome: string; risposta: RispostaBonifico }>();
const emit = defineEmits<{ scegli: [risposta: RispostaBonifico] }>();

const { euro } = useCurrencyFormatter();

const uno = computed(() => props.bonifici.length === 1 ? props.bonifici[0] : null);
const perLeRate = (b: BonificoSegnalato) => b.rate === '' ? '' : `, per ${b.rate}`;
/** Il compito è ancora aperto, ma un incasso con quella cifra c'è già: chi registra lo sa prima di rispondere. */
const giaArrivato = (b: BonificoSegnalato) => b.gia_arrivato === null ? '' : `Un incasso con la stessa cifra c'è già, del ${giornoItaliano(b.gia_arrivato)}: può essere quello.`;
const opzioni = computed<Array<{ valore: number | 'altro'; testo: string }>>(() => uno.value !== null
    ? [{ valore: uno.value.compito, testo: 'Sì, è questo' }, { valore: 'altro', testo: 'No, è un altro versamento' }]
    : [...props.bonifici.map(b => ({ valore: b.compito, testo: `${euro(b.importo)} del ${giornoItaliano(b.giorno)}` })), { valore: 'altro' as const, testo: 'Nessuno di questi' }]);
const spiegazione = computed(() => {
    if (props.risposta === 'altro') {
        return uno.value !== null ? 'Il bonifico segnalato resta da registrare, e il suo compito resta aperto.' : 'I bonifici segnalati restano da registrare, e i loro compiti restano aperti.';
    }

    return props.risposta === null
        ? 'Se è questo, con l\'incasso si chiude anche il compito della segnalazione.'
        : `Con l'incasso si chiude anche il compito della segnalazione, e il portale di ${props.nome} è aggiornato subito.`;
});
</script>

<template>
    <div data-testid="bonifico-segnalato" class="rounded-md border border-sky-200 bg-sky-50/60 p-2.5 dark:border-sky-900/50 dark:bg-sky-950/20">
        <p v-if="uno" class="text-xs font-semibold leading-snug text-slate-800 dark:text-slate-100">
            {{ nome }} ha segnalato un bonifico di {{ euro(uno.importo) }} il {{ giornoItaliano(uno.giorno) }}{{ perLeRate(uno) }}: è questo?
            <span v-if="uno.gia_arrivato" class="mt-0.5 block text-[11px] font-normal text-slate-600 dark:text-slate-300">{{ giaArrivato(uno) }}</span>
        </p>
        <template v-else>
            <p class="text-xs font-semibold leading-snug text-slate-800 dark:text-slate-100">{{ nome }} ha segnalato {{ bonifici.length }} bonifici: è uno di questi?</p>
            <ul class="mt-1 list-disc space-y-0.5 pl-4 text-[11px] leading-snug text-slate-600 dark:text-slate-300">
                <li v-for="b in bonifici" :key="b.compito">{{ euro(b.importo) }} il {{ giornoItaliano(b.giorno) }}{{ perLeRate(b) }}<template v-if="b.gia_arrivato">. {{ giaArrivato(b) }}</template></li>
            </ul>
        </template>
        <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Bonifico segnalato dal portale">
            <Button
                v-for="o in opzioni"
                :key="o.valore"
                type="button"
                size="sm"
                variant="outline"
                role="radio"
                :aria-checked="risposta === o.valore"
                :data-testid="`bonifico-segnalato-${o.valore}`"
                class="h-[30px] px-3 text-xs font-semibold"
                :class="risposta === o.valore ? 'border-sky-600 bg-sky-50 text-sky-800 ring-1 ring-sky-600 dark:bg-sky-950/40 dark:text-sky-200' : 'bg-white dark:bg-slate-900'"
                @click="emit('scegli', o.valore)"
            >{{ o.testo }}</Button>
        </div>
        <p class="mt-1.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400">{{ spiegazione }}</p>
    </div>
</template>
