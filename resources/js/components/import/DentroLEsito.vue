<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Ciò che si legge aprendo una riga dell'esito: perché non è entrata, il totale dei saldi, le cose da controllare con il pulsante per andarle a
 * sistemare, e in fondo quelle che non chiedono niente.
 */
import { CircleAlert, CircleCheck, TriangleAlert } from 'lucide-vue-next';
import { PULSANTE_CHIARO } from '@/components/impostazioni/caselle/classi';
import type { PrerequisitoMancante, VoceEsito } from './esito';

defineProps<{
    perche: PrerequisitoMancante[];
    /** Dove si scrivono a mano i saldi lasciati fuori. */
    urlSaldi: string | null;
    /** Il totale dei saldi confrontato con quello scritto nel file; null quando non c'è niente da dire. */
    totale: { scarto: string; quadra: boolean; entrati: boolean } | null;
    controllare: VoceEsito[];
    note: VoceEsito[];
}>();

const BOX = 'flex gap-2 rounded-md border border-border bg-muted/30 px-3 py-2 text-[13px] leading-snug';
</script>

<template>
    <div class="space-y-2">
        <div v-for="p in perche" :key="p.codice" :class="BOX" data-perche>
            <TriangleAlert class="mt-0.5 size-3.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
            <div class="min-w-0 flex-1 sm:flex sm:items-start sm:gap-4">
                <div class="min-w-0 flex-1 break-words">
                    <p class="font-medium text-foreground">{{ p.cosa_manca }}</p>
                    <p class="mt-0.5 text-xs text-muted-foreground">{{ p.rimedio }}</p>
                </div>
                <a v-if="urlSaldi" :href="urlSaldi" :class="[PULSANTE_CHIARO, 'mt-2 sm:mt-0']">Vai ai saldi</a>
            </div>
        </div>

        <p v-if="totale?.quadra" class="flex items-start gap-1.5 text-xs leading-snug text-muted-foreground" data-totale>
            <CircleCheck class="mt-px size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
            <span>La somma delle righe è uguale al totale scritto nel file: scarto <span class="font-medium whitespace-nowrap text-foreground tabular-nums">{{ totale.scarto }}</span>.</span>
        </p>
        <div v-else-if="totale" :class="BOX" data-totale>
            <CircleAlert class="mt-0.5 size-3.5 shrink-0 text-rose-600 dark:text-rose-300" aria-hidden="true" />
            <div class="min-w-0 break-words">
                <p class="font-medium text-foreground">
                    La somma delle righe non è uguale al totale scritto nel file: scarto <span class="whitespace-nowrap tabular-nums">{{ totale.scarto }}</span>.
                </p>
                <p v-if="!totale.entrati" class="mt-0.5 text-xs text-muted-foreground">
                    I saldi non sono entrati: un pregresso sbagliato si trascina in ogni riparto. Riesporta il riparto completo, senza filtri e senza righe
                    cancellate a mano, e ricaricalo: il resto è già in archivio e non si perde.
                </p>
            </div>
        </div>

        <div v-for="v in controllare" :key="v.chiave" :class="BOX" :data-voce="v.chiave">
            <TriangleAlert class="mt-0.5 size-3.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
            <div class="min-w-0 flex-1 sm:flex sm:items-start sm:gap-4">
                <div class="min-w-0 flex-1 break-words">
                    <p class="font-medium text-foreground">{{ v.titolo }}</p>
                    <p v-for="(m, i) in v.altre" :key="i" class="font-medium text-foreground">{{ m }}</p>
                    <p v-if="v.nomi.length" class="mt-0.5 text-xs text-foreground">{{ v.nomi.join(' · ') }}</p>
                    <p v-if="v.testo" class="mt-0.5 text-xs text-muted-foreground">{{ v.testo }}</p>
                </div>
                <a v-if="v.destinazione" :href="v.destinazione.url" :class="[PULSANTE_CHIARO, 'mt-2 sm:mt-0']">{{ v.destinazione.etichetta }}</a>
            </div>
        </div>

        <div v-if="note.length" class="space-y-1.5 text-xs leading-snug" :class="{ 'pt-1': controllare.length || totale || perche.length }" data-note>
            <p v-for="v in note" :key="v.chiave" class="break-words text-muted-foreground">
                <span class="font-medium text-foreground">{{ [v.titolo, ...v.altre].join(' ') }}</span>
                <template v-if="v.nomi.length">{{ ' ' }}{{ v.nomi.join(' · ') }}.</template>
                <template v-if="v.testo">{{ ' ' }}{{ v.testo }}</template>
            </p>
        </div>
    </div>
</template>
