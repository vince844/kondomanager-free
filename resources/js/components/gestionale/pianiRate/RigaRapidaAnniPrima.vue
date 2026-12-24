<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script lang="ts">
/** La riga che il server prepara (`RigaRapidaDellEstrattoConto`): importi in centesimi, positivo = debito, negativo = credito. */
export type RigaRapida = {
    rate: Array<{ esercizio_id: number; anno: string; numero: number; totale_cents: number }>;
    rate_totale_cents: number;
    /**
     * `unita`: il nome dell'unità per un saldo dell'unità senza persona, altrimenti null. Dopo una successione con «Arretrato agli eredi» (decisione 1750):
     * `ereditato_da` chi è morto, `di_cents` il saldo intero quando qui ce n'è una parte, `agli_eredi_cents` nell'estratto conto del defunto quanto è passato.
     */
    saldi: Array<{ importo_cents: number; etichetta: string; esercizio_origine_anno: string | null; unita: string | null; di_cents?: number; ereditato_da?: string; agli_eredi_cents?: number }>;
    /**
     * Decisione 1222 (1): il conguaglio di un passaggio che nessun piano ha preso, in un esercizio finito prima. `passaggio` con la preposizione
     * («della vendita del 01/07/2026»), `anno` quello dei suoi saldi; `anno_in_corso` quello del piano che lo prenderà.
     */
    conguagli?: Array<{ importo_cents: number; passaggio: string; anno: string }>;
    anno_in_corso?: string;
};
</script>

<script setup lang="ts">
/**
 * La riga rapida in testa all'estratto conto di una persona, con l'esercizio in corso in testa: risponde subito a una telefonata. Dice quanto resta da
 * pagare delle rate degli anni prima, per anno (l'anno porta a quell'esercizio nella stessa pagina), i saldi che il nuovo esercizio ha riportato,
 * con l'origine, anche quelli ereditati da chi è morto (1750), e il conguaglio di un passaggio rimasto nei saldi di un anno prima (1222). Senza niente di
 * questo, o con la riga nulla, non c'è.
 *
 * Il collegamento lo costruisce la pagina (`indirizzoDi`), con lo stesso indirizzo del menu degli esercizi.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { euroTesto } from '@/lib/gestionale/debiti/rateScadute';

const props = defineProps<{
    riga: RigaRapida | null;
    /** L'indirizzo dell'estratto conto con quell'esercizio in testa. */
    indirizzoDi: (esercizioId: number) => string;
}>();

const visibile = computed(() => !!props.riga && (props.riga.rate.length > 0 || props.riga.saldi.length > 0 || (props.riga.conguagli?.length ?? 0) > 0));
/** Fra un anno e l'altro: una virgola, e «e» prima dell'ultimo. */
const separatore = (i: number, quanti: number) => (i === quanti - 1 ? ' e ' : ', ');
</script>

<template>
    <div v-if="visibile && riga" data-testid="riga-rapida"
        class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-lg border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs text-slate-700 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-300">
        <span class="rounded-md border border-slate-300 bg-white px-1.5 py-0.5 font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Dagli anni prima</span>
        <span v-if="riga.rate.length" data-testid="riga-rapida-rate">Rate non pagate degli anni prima: <template v-if="riga.rate.length > 1"><span class="font-semibold text-slate-900 dark:text-slate-100">{{ euroTesto(riga.rate_totale_cents) }}</span>, </template><template v-for="(r, i) in riga.rate" :key="r.esercizio_id"><template v-if="i > 0">{{ separatore(i, riga.rate.length) }}</template><span :class="riga.rate.length === 1 ? 'font-semibold text-slate-900 dark:text-slate-100' : ''">{{ euroTesto(r.totale_cents) }}</span> (<Link :href="indirizzoDi(r.esercizio_id)" data-testid="riga-rapida-anno" class="font-semibold text-indigo-600 hover:underline underline-offset-2 dark:text-indigo-400">{{ r.anno }}</Link>)</template></span>
        <span v-for="(s, i) in riga.saldi" :key="i" data-testid="riga-rapida-saldo">{{ s.importo_cents < 0 ? 'Credito riportato' : 'Saldo riportato' }}<template v-if="s.unita"> sull'unità {{ s.unita }}</template><template v-if="s.ereditato_da">, ereditato da {{ s.ereditato_da }}</template>: <span class="font-semibold text-slate-900 dark:text-slate-100">{{ euroTesto(Math.abs(s.importo_cents)) }}</span><template v-if="s.di_cents"> di {{ euroTesto(Math.abs(s.di_cents)) }}</template><template v-if="s.importo_cents < 0">{{ s.esercizio_origine_anno ? `, dall'esercizio ${s.esercizio_origine_anno}` : '' }}</template><template v-else>, {{ s.etichetta }}</template><template v-if="s.agli_eredi_cents">; {{ euroTesto(Math.abs(s.agli_eredi_cents)) }} sono passati agli eredi</template></span>
        <span v-for="(g, i) in riga.conguagli ?? []" :key="'c' + i" data-testid="riga-rapida-conguaglio">Conguaglio {{ g.passaggio }}: <span class="font-semibold text-slate-900 dark:text-slate-100">{{ euroTesto(Math.abs(g.importo_cents)) }}</span> {{ g.importo_cents < 0 ? 'di credito' : 'da versare' }} ({{ g.anno }})<template v-if="riga.anno_in_corso">, lo prende un piano rate del {{ riga.anno_in_corso }}</template></span>
    </div>
</template>
