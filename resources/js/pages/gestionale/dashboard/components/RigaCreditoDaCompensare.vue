<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una persona di «Crediti da compensare», nella card e nella finestra con l'elenco intero: il nome, il credito, la frase che dice quale rata copre,
 * «Compensa» (apre «Nuovo incasso» già puntato sulla rata) e «Rimborsa» (l'estratto conto della persona).
 *
 * L'acconto dove la persona non ha quote (decisioni 1354 e 1358, bozza 1) ha sotto il nome la frase «Senza quote nella gestione …: spostalo o rimborsalo»
 * e due pulsanti, «Sposta…» e «Rimborsa…», che non aprono niente da soli: dicono alla card quale acconto, e le due finestre le monta la card, una volta
 * (la riga si disegna due volte, nella card e nell'elenco intero). Il nome porta all'estratto conto. L'acconto di chi ha quote resta com'era.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { fraseDelloSposta } from '@/lib/gestionale/incassi/acconto';

export interface CreditoDaCompensare {
    anagrafica_id: number;
    /** Per la chiave della riga: una persona può avere un credito e un acconto (decisione 1311). */
    chiave?: string;
    /** L'acconto di chi ha versato senza avere ancora una rata: non c'è niente da compensare, la riga porta all'estratto conto. */
    acconto?: boolean;
    /** L'unità della persona, per l'acconto. */
    unita?: string | null;
    /** La gestione dell'acconto, il suo saldo e la parte che si può spostare (centesimi), per le due finestre. */
    gestione_id?: number;
    gestione?: string;
    saldo?: number;
    utile?: number;
    /** La persona non ha quote nella gestione dell'acconto: si sposta o si rimborsa. */
    senza_quote?: boolean;
    nome: string;
    totale_formatted: string;
    /** Quanto di quel credito è davvero spendibile sulle rate aperte, in centesimi. */
    compensabile_cents: number;
    /** Se la riga porta da qualche parte: c'è un bersaglio, oppure c'è debito su un'altra gestione. */
    azionabile: boolean;
    compensabile_formatted: string;
    /** La frase che dice quale rata copre, o che non c'è niente da coprire. */
    copre: string;
    rata_bersaglio_id: number | null;
    url: string;
    /** L'estratto conto della persona: dove il credito si rimborsa. */
    url_estratto_conto?: string;
}

const props = defineProps<{ credito: CreditoDaCompensare }>();
const emit = defineEmits<{ (e: 'sposta', credito: CreditoDaCompensare): void; (e: 'rimborsa', credito: CreditoDaCompensare): void }>();

const senzaQuote = computed(() => !!props.credito.acconto && !!props.credito.senza_quote && props.credito.gestione_id !== undefined);
</script>

<template>
    <div data-testid="riga-credito" class="rounded-lg border px-2.5 py-2"
        :class="credito.azionabile ? 'bg-blue-50/50 dark:bg-blue-900/10 border-blue-100 dark:border-blue-900/30' : 'bg-slate-50/60 dark:bg-slate-800/30 border-slate-100 dark:border-slate-800'">
        <div class="flex items-baseline justify-between gap-2">
            <Link v-if="senzaQuote && credito.url_estratto_conto" :href="credito.url_estratto_conto" class="min-w-0 truncate text-sm font-medium text-slate-700 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-500 dark:text-slate-200" data-testid="nome-acconto">{{ credito.nome }}<template v-if="credito.unita">, {{ credito.unita }}</template></Link>
            <span v-else class="min-w-0 truncate text-sm font-medium text-slate-700 dark:text-slate-200">{{ credito.nome }}<template v-if="credito.unita">, {{ credito.unita }}</template></span>
            <span class="flex shrink-0 items-baseline gap-1.5">
                <span v-if="credito.acconto" data-testid="badge-acconto" class="rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">Acconto</span>
                <span class="text-sm font-bold tabular-nums text-blue-700 dark:text-blue-300">{{ credito.totale_formatted }}</span>
            </span>
        </div>
        <p v-if="senzaQuote" class="mt-0.5 text-xs font-medium leading-snug text-slate-900 dark:text-slate-100" data-testid="senza-quote">{{ fraseDelloSposta(credito.gestione ?? '') }}</p>
        <p class="mt-0.5 text-xs leading-snug" :class="credito.compensabile_cents > 0 ? 'text-blue-800/80 dark:text-blue-200/80' : 'text-slate-500 dark:text-slate-400 italic'">{{ credito.copre }}</p>
        <div v-if="senzaQuote" class="mt-1.5 grid grid-cols-2 gap-1.5">
            <Button size="sm" variant="outline" class="h-8 w-full px-2 text-xs" data-testid="sposta-acconto" @click="emit('sposta', credito)">Sposta…</Button>
            <Button size="sm" variant="outline" class="h-8 w-full px-2 text-xs" data-testid="rimborsa-acconto" @click="emit('rimborsa', credito)">Rimborsa…</Button>
        </div>
        <div v-else-if="credito.acconto && credito.url_estratto_conto" class="mt-1.5">
            <Link :href="credito.url_estratto_conto" class="block w-full" data-testid="estratto-conto-acconto">
                <Button size="sm" variant="outline" class="h-8 w-full px-2 text-xs" tabindex="-1">Estratto conto</Button>
            </Link>
        </div>
        <div v-else class="mt-1.5 grid grid-cols-2 gap-1.5">
            <Link v-if="credito.azionabile" :href="credito.url" class="w-full" data-testid="compensa">
                <Button size="sm" variant="outline" class="h-8 w-full px-2 text-xs" tabindex="-1">Compensa</Button>
            </Link>
            <Link v-if="credito.url_estratto_conto" :href="credito.url_estratto_conto" class="w-full" :class="{ 'col-start-2': !credito.azionabile }" data-testid="rimborsa">
                <Button size="sm" variant="outline" class="h-8 w-full px-2 text-xs" tabindex="-1">Rimborsa</Button>
            </Link>
        </div>
    </div>
</template>
