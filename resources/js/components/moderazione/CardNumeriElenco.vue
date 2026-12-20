<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le card sotto le linguette delle pagine «Allegati» e «Commenti» dello studio (decisioni 940 e 971), come quelle
 * dell'archivio dei documenti: «Nelle segnalazioni», «Nelle comunicazioni», «Questo mese». Ognuna si accende e si spegne
 * da sola, e vale insieme alla linguetta; la pagina dice quali sono accese e che cosa fa un clic. Le colonne seguono
 * quante card ci sono.
 *
 * La card accesa ha la X che toglie il filtro nel quadratino nero delle segnalazioni, come tutte le card filtro dello studio (decisione 1468).
 */
import type { Component } from 'vue';
import { X } from 'lucide-vue-next';

export interface CardNumero {
    chiave: string;
    etichetta: string;
    numero: number;
    attiva: boolean;
    /** L'icona accanto all'etichetta; senza, un pallino di questo colore. */
    icona?: Component;
    pallino?: string;
    /** Una nota rossa accanto al numero, per ciò che preme (per esempio «2 urgenti» delle segnalazioni). */
    nota?: string;
    /** Il colore della nota quando non è un allarme: allora va a capo invece di accorciarsi. */
    coloreNota?: string;
    /** Il colore del numero quando non è zero: solo dove il numero è uno stato. */
    colore?: string;
    /** Accesa quando non c'è nessun filtro: non ha la croce, perché non c'è niente da togliere. */
    senzaCroce?: boolean;
    /** Una card che non si clicca, come quelle a zero con `porta` (una categoria senza niente, decisione 1451): spenta, e non prepara niente. */
    senzaClic?: boolean;
}

const props = defineProps<{
    card: CardNumero[];
    nome: string;
    ariaLabel: string;
    /** Le card non filtrano: portano al punto della pagina di cui parlano. Non restano premute, e a zero non portano da nessuna parte. */
    porta?: boolean;
}>();

const emit = defineEmits<{
    (e: 'scegli', chiave: string): void;
    /** Il mouse sopra una card, o il tocco, o il tasto Tab: la pagina può preparare la risposta del clic (12/12/2026). Non con `porta`. */
    (e: 'prepara', chiave: string): void;
}>();

function prepara(voce: CardNumero): void {
    if (!props.porta && !voce.senzaClic) emit('prepara', voce.chiave);
}

// Le cifre all'italiana, con il punto anche nelle quattro cifre («1.250»).
const cifra = new Intl.NumberFormat('it-IT', { useGrouping: 'always' } as Intl.NumberFormatOptions);
const COLONNE: Record<number, string> = { 1: 'grid-cols-1', 2: 'grid-cols-2', 3: 'grid-cols-2 sm:grid-cols-3', 4: 'grid-cols-2 sm:grid-cols-4', 5: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5' };
</script>

<template>
    <div :data-card-riepilogo="nome" role="group" :aria-label="ariaLabel" class="grid gap-2.5 sm:gap-3" :class="COLONNE[card.length]">
        <button
            v-for="(voce, i) in card"
            :key="voce.chiave"
            type="button"
            :data-card-filtro="voce.chiave"
            :aria-pressed="porta ? undefined : voce.attiva ? 'true' : 'false'"
            :disabled="(porta && voce.numero === 0) || voce.senzaClic"
            class="flex min-w-0 cursor-pointer items-start justify-between gap-2 rounded-xl border bg-card px-3.5 py-2.5 text-left shadow-2xs transition-all hover:bg-muted/35 disabled:cursor-default disabled:hover:bg-card sm:px-4 sm:py-3"
            :class="[voce.attiva ? 'border-foreground ring-1 ring-foreground' : 'border-border', card.length === 3 && i === 2 ? 'col-span-2 sm:col-span-1' : '', card.length === 5 && i === 0 ? 'col-span-2 lg:col-span-1' : '']"
            @click="emit('scegli', voce.chiave)"
            @pointerenter="prepara(voce)"
            @focus="prepara(voce)"
        >
            <div class="min-w-0">
                <div class="flex min-w-0 items-center gap-1.5 text-xs leading-snug font-medium text-muted-foreground">
                    <component :is="voce.icona" v-if="voce.icona" class="size-3 shrink-0" aria-hidden="true" />
                    <span v-else class="size-2 shrink-0 rounded-full" :class="voce.pallino ?? 'bg-foreground'" aria-hidden="true" />
                    <span class="truncate">{{ voce.etichetta }}</span>
                </div>
                <div class="mt-1 flex items-baseline gap-x-2" :class="{ 'flex-wrap': voce.coloreNota }">
                    <span class="text-xl font-bold tracking-tight tabular-nums sm:text-2xl" :class="voce.numero === 0 ? 'text-muted-foreground' : (voce.colore ?? 'text-foreground')">
                        {{ cifra.format(voce.numero) }}
                    </span>
                    <span v-if="voce.nota" data-nota-card class="text-xs" :class="voce.coloreNota ?? 'truncate font-medium text-red-600 dark:text-red-400'">{{ voce.nota }}</span>
                </div>
            </div>
            <span v-if="voce.attiva && !voce.senzaCroce" class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-neutral-950 text-white dark:bg-white dark:text-neutral-950" aria-hidden="true">
                <X class="size-3" />
            </span>
        </button>
    </div>
</template>
