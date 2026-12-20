<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I saldi di apertura nella schermata di conferma, con la riga della quadratura: il totale non l'abbiamo chiesto, l'abbiamo letto nel file.
 *
 * Tre stati, non due: quadra, non quadra, e **non c'era niente da quadrare**. Senza un totale nel file non c'è né verde né rosso: accusare chi
 * non ha sbagliato è il difetto che questo importatore esiste per non commettere.
 */
import { CircleAlert, CircleCheck } from 'lucide-vue-next';

export type Saldi = {
    righe: number; totale_riferimento: string | null; somma_righe: string;
    arrotondamenti: string; scarto: string | null; quadra: boolean;
    /** Da dove vengono le righe: «riparto consuntivo», «foglio dei saldi». */
    fonte: string;
    /** C'è un totale con cui confrontarsi? Senza, non c'è né verde né rosso: non c'è giudizio. */
    verificabile: boolean;
    da_titolari_cessati: number; importo_cessati: string;
    /** Quanti saldi dichiarano l'esercizio d'origine, e quali esercizi scritti non sono quello del file (si cercano in archivio). */
    con_esercizio_origine?: number; esercizi_origine_da_cercare?: string[];
};

defineProps<{
    saldi: Saldi;
    /** Perché i saldi non entrano, con la strada per correggere il file (Coda 759). Vuoto se entrano. */
    motivi: { codice: string; motivo: string; strada: string }[];
    /** I saldi sono l'unica cosa che ferma la conferma: il resto si può importare. */
    senzaPossibile: boolean;
}>();

const RIGA = 'flex items-baseline justify-between gap-3 py-1';
const PICCOLA = [RIGA, 'text-xs text-muted-foreground'];
const CIFRA = 'whitespace-nowrap tabular-nums';
</script>

<template>
    <div class="text-[13px]">
        <dl>
            <div v-if="saldi.verificabile" :class="RIGA">
                <dt class="text-muted-foreground">Saldo finale scritto nel tuo riparto</dt>
                <dd class="font-medium text-foreground" :class="CIFRA">{{ saldi.totale_riferimento }}</dd>
            </div>
            <div :class="RIGA">
                <dt class="text-muted-foreground">Somma delle {{ saldi.righe }} righe che sto importando</dt>
                <dd class="font-medium text-foreground" :class="CIFRA">{{ saldi.somma_righe }}</dd>
            </div>
            <!-- Gli arrotondamenti sono una riga della stampa di Danea: su un foglio compilato a mano non esiste, e a zero la si cercherebbe. -->
            <div v-if="saldi.verificabile" :class="PICCOLA">
                <dt>Arrotondamenti del riparto, assorbiti</dt>
                <dd :class="CIFRA">{{ saldi.arrotondamenti }}</dd>
            </div>
            <div v-if="saldi.da_titolari_cessati" :class="PICCOLA">
                <dt>Di cui su titolari cessati, portati sull'unità (art. 63)</dt>
                <dd :class="CIFRA">{{ saldi.importo_cessati }}</dd>
            </div>
            <div v-if="saldi.verificabile" class="mt-1.5 flex items-baseline justify-between gap-3 border-t border-border pt-2.5">
                <dt class="font-semibold text-foreground">Scarto</dt>
                <dd
                    class="flex items-center gap-1.5 text-base font-semibold"
                    :class="[CIFRA, saldi.quadra ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400']"
                >
                    {{ saldi.scarto }}
                    <CircleCheck v-if="saldi.quadra" class="size-4" aria-hidden="true" />
                </dd>
            </div>
        </dl>

        <p v-if="saldi.con_esercizio_origine" data-testid="saldi-esercizio-origine" class="mt-2 text-xs leading-snug text-muted-foreground">
            {{ saldi.con_esercizio_origine === 1 ? '1 saldo dichiara' : `${saldi.con_esercizio_origine} saldi dichiarano` }} l'esercizio d'origine.
            <template v-if="saldi.esercizi_origine_da_cercare?.length === 1">
                «{{ saldi.esercizi_origine_da_cercare[0] }}» non è l'esercizio di questo file: lo cerco fra gli esercizi del condominio quando
                importi; se non c'è, quei saldi entrano con l'origine non dichiarata.
            </template>
            <template v-else-if="saldi.esercizi_origine_da_cercare?.length">
                {{ saldi.esercizi_origine_da_cercare.map((e) => `«${e}»`).join(', ') }} non sono esercizi di questo file: li cerco fra gli esercizi
                del condominio quando importi; se non ci sono, quei saldi entrano con l'origine non dichiarata.
            </template>
        </p>

        <div v-if="motivi.length" class="mt-2 flex gap-2 rounded-md border border-border bg-muted/30 px-3 py-2 leading-snug" data-saldi-motivo>
            <CircleAlert class="mt-0.5 size-3.5 shrink-0 text-rose-600 dark:text-rose-300" aria-hidden="true" />
            <div class="min-w-0 space-y-1 break-words">
                <p class="font-medium text-foreground">I saldi non entrano.</p>
                <p v-for="m in motivi" :key="m.codice" class="text-xs text-muted-foreground">{{ m.motivo }} {{ m.strada }}</p>
                <p v-if="senzaPossibile" class="text-xs text-muted-foreground">Oppure importa il resto senza i saldi.</p>
            </div>
        </div>
        <p v-else-if="saldi.verificabile" class="mt-2 text-xs leading-snug text-muted-foreground">
            Il totale non te l'ho chiesto: è scritto dentro il file che hai caricato. Se non tornasse, i saldi non entrerebbero.
        </p>
        <p v-if="!saldi.verificabile" class="mt-2 text-xs leading-snug text-muted-foreground">
            Questo file non porta un totale di controllo: la somma è quella di ciò che hai scritto tu. Confrontala con l'ultimo rendiconto
            approvato prima di emettere il primo piano rate.
        </p>
    </div>
</template>
