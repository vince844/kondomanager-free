<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto che si apre sul punto della linea del tempo (decisione 1533 (5), seconda bozza): il giorno per esteso, il totale con la barra del
 * versato, una riga per rata col segno della linea, una nota, e da Casa il pulsante verso la pagina della posizione. Le frecce passano al giorno prima e
 * a quello dopo senza chiudere. Le cifre sono del server; qui niente somme.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { getActiveLanguage, trans, transChoice } from 'laravel-vue-i18n';
import { ArrowRight, Check, ChevronLeft, ChevronRight, Info, X } from 'lucide-vue-next';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { classiDelPuntoDellaRata } from '@/lib/portale/casa';
import {
    giornoPerEsteso,
    haLeParti,
    notaDelGiorno,
    percentoVersato,
    pezziDelloStato,
    puntoVicino,
    residuoDelPunto,
    fuoriDalTotale,
    type PezzoDelloStato,
} from '@/lib/portale/cassettoDelGiorno';
import { CLASSE_PULSANTE_NERO } from '@/lib/portale/elenco';
import { classiDelTono, giornoInItaliano, pallinoDelTono, tonoDelloStato } from '@/lib/portale/posizione';
import type { ParteDelPunto, RataNelGrafico } from '@/types/portale';

defineOptions({
    name: 'CassettoDelGiorno',
});

const props = withDefaults(
    defineProps<{
        punti: RataNelGrafico[];
        /** Il punto aperto, o `null` col cassetto chiuso. */
        indice: number | null;
        /** Il credito e lo scaduto della persona nel palazzo, per la nota del credito (1525 (2)). */
        credito?: number;
        scaduto?: number;
        /** Il credito netto del riepilogo, gestione per gestione (decisione 1554 (4)): la nota del credito solo se ogni gestione copre il suo scaduto. */
        creditoNetto?: number | null;
        /** Da Casa: l'indirizzo della pagina della posizione. Nella posizione stessa non serve. */
        posizioneHref?: string | null;
    }>(),
    { credito: 0, scaduto: 0, creditoNetto: null, posizioneHref: null },
);

const emit = defineEmits<{
    'update:indice': [indice: number | null];
}>();

const { euro } = useCurrencyFormatter();

const punto = computed(() => (props.indice !== null && haLeParti(props.punti[props.indice]) ? props.punti[props.indice] : null));
const parti = computed<ParteDelPunto[]>(() => punto.value?.parti ?? []);
const prima = computed(() => (props.indice === null ? null : puntoVicino(props.punti, props.indice, -1)));
const dopo = computed(() => (props.indice === null ? null : puntoVicino(props.punti, props.indice, 1)));
const percento = computed(() => (punto.value ? percentoVersato(punto.value) : 0));
const lingua = computed(() => (getActiveLanguage() ?? 'it').slice(0, 2));

const titolo = computed(() => {
    if (!punto.value) {
        return '';
    }

    return punto.value.giorno ? giornoPerEsteso(punto.value.giorno, lingua.value) : punto.value.etichetta;
});

const nota = computed(() => {
    const scelta = punto.value ? notaDelGiorno(punto.value, props.credito, props.scaduto, props.creditoNetto) : null;
    switch (scelta?.tipo) {
        case 'segno':
            return trans('portale.casa.cassetto.nota_segno', { rata: scelta.rata });
        case 'credito':
            return trans('portale.casa.cassetto.nota_credito', { importo: euro(props.credito) });
        case 'non_emesse':
            return trans('portale.casa.cassetto.nota_non_emesse');
        default:
            return null;
    }
});

function testoDelPezzo(pezzo: PezzoDelloStato): string {
    switch (pezzo.chiave) {
        case 'pagata_il':
            return trans('portale.casa.linea.pagata_il', { giorno: giornoInItaliano(pezzo.giorno) });
        case 'scaduta_da':
            return transChoice('portale.casa.cassetto.scaduta_da', pezzo.giorni);
        case 'versati':
            return trans('portale.casa.cassetto.versati', { importo: euro(pezzo.importo) });
        case 'da_pagare':
            return trans('portale.casa.cassetto.da_pagare', { importo: euro(pezzo.importo) });
        case 'coperta':
            return trans('portale.casa.cassetto.coperta');
        case 'dal_credito':
            return trans('portale.casa.cassetto.dal_credito', { importo: euro(pezzo.importo) });
        default:
            return trans(`portale.casa.linea.stati.${pezzo.stato}`);
    }
}

function rigaDelloStato(parte: ParteDelPunto): string {
    return pezziDelloStato(parte).map(testoDelPezzo).join(' · ');
}

function chiudi(): void {
    emit('update:indice', null);
}

const CLASSE_FRECCIA =
    'inline-flex size-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card text-muted-foreground shadow-2xs transition-colors hover:bg-muted/60 hover:text-foreground disabled:cursor-default disabled:opacity-40 disabled:hover:bg-card dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 dark:disabled:hover:bg-neutral-800';
</script>

<template>
    <Sheet :open="punto !== null" @update:open="(aperto: boolean) => !aperto && chiudi()">
        <SheetContent data-cassetto="giorno" class="flex w-full flex-col gap-0 overflow-y-auto p-0 sm:max-w-[400px] [&>button]:hidden">
            <template v-if="punto">
                <div class="flex items-center gap-1.5 px-5 pt-4">
                    <span class="flex-1 text-xs text-muted-foreground">{{ trans('portale.casa.cassetto.sopra') }}</span>
                    <button
                        type="button"
                        data-azione="giorno-prima"
                        :class="CLASSE_FRECCIA"
                        :disabled="prima === null"
                        :aria-label="trans('portale.casa.cassetto.giorno_prima')"
                        @click="prima !== null && emit('update:indice', prima)"
                    >
                        <ChevronLeft class="size-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        data-azione="giorno-dopo"
                        :class="CLASSE_FRECCIA"
                        :disabled="dopo === null"
                        :aria-label="trans('portale.casa.cassetto.giorno_dopo')"
                        @click="dopo !== null && emit('update:indice', dopo)"
                    >
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        data-azione="chiudi"
                        class="inline-flex size-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                        :aria-label="trans('portale.guida.chiudi')"
                        @click="chiudi"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </button>
                </div>

                <SheetHeader class="gap-0.5 px-5 pt-1 pb-0 text-left">
                    <SheetTitle data-campo="giorno" class="text-lg font-semibold tracking-tight text-foreground">{{ titolo }}</SheetTitle>
                    <SheetDescription data-campo="quante" class="text-[13px] text-muted-foreground">
                        {{ transChoice('portale.casa.cassetto.quante', parti.length) }}
                    </SheetDescription>
                </SheetHeader>

                <div data-riquadro="totale" class="px-5 pt-4 pb-4">
                    <div class="flex items-baseline gap-2">
                        <span data-campo="totale" class="text-[26px] leading-none font-semibold tracking-tight text-foreground tabular-nums">
                            <ImportoEuro :centesimi="punto.importo" />
                        </span>
                        <span v-if="percento > 0" data-campo="percento" class="text-xs text-muted-foreground tabular-nums">
                            {{ trans('portale.casa.cassetto.percento', { percento: String(percento) }) }}
                        </span>
                    </div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                        <div data-barra :class="['h-full rounded-full', pallinoDelTono('positivo')]" :style="{ width: `${percento}%` }" />
                    </div>
                    <p data-campo="cifre" class="mt-2 text-xs text-muted-foreground tabular-nums">
                        {{ trans('portale.casa.linea.saldo_parziale', { versato: euro(punto.versato ?? 0), residuo: euro(residuoDelPunto(punto)) }) }}
                    </p>
                </div>

                <ul data-elenco="parti" class="mx-5 divide-y divide-border/60 border-t border-border/60">
                    <li
                        v-for="parte in parti"
                        :key="parte.id"
                        :data-parte="parte.id"
                        :data-stato="parte.stato"
                        class="grid grid-cols-[18px_minmax(0,1fr)_auto] gap-x-3 gap-y-0.5 py-3"
                    >
                        <span
                            data-segno
                            aria-hidden="true"
                            :class="['mt-px flex size-[18px] items-center justify-center rounded-full border-2', classiDelPuntoDellaRata(parte.stato)]"
                        >
                            <Check v-if="parte.stato === 'pagata' || parte.stato === 'credito'" class="size-[11px]" :stroke-width="3" />
                        </span>
                        <span data-campo="titolo" class="min-w-0 text-sm font-semibold text-foreground">
                            {{ parte.titolo }}<template v-if="parte.unita"> · {{ parte.unita }}</template>
                        </span>
                        <span data-campo="importo" class="text-sm font-semibold whitespace-nowrap text-foreground tabular-nums">
                            <ImportoEuro :centesimi="parte.importo" />
                        </span>
                        <span data-campo="piano" class="col-span-2 col-start-2 text-xs text-muted-foreground">
                            {{ parte.piano }}<template v-if="punto && fuoriDalTotale(punto, parte) === 'a_parte'"><span data-campo="a-parte"> · {{ trans('portale.casa.cassetto.a_parte') }}</span></template>
                        </span>
                        <span data-campo="stato" :class="['col-span-2 col-start-2 text-xs', classiDelTono(tonoDelloStato(parte.stato))]">
                            {{ rigaDelloStato(parte) }}<template v-if="punto && fuoriDalTotale(punto, parte) === 'non_richiesta'"><span data-campo="fuori"> · {{ trans('portale.casa.cassetto.fuori_dal_totale') }}</span></template>
                        </span>
                    </li>
                </ul>

                <p v-if="nota" data-campo="nota" class="mx-5 mt-2 flex items-start gap-2 rounded-lg bg-muted/50 px-3 py-2.5 text-xs text-muted-foreground">
                    <Info class="mt-px size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ nota }}</span>
                </p>

                <div v-if="posizioneHref" class="mt-auto px-5 pt-6 pb-5">
                    <Link :href="posizioneHref" prefetch data-azione="apri-posizione" :class="[CLASSE_PULSANTE_NERO, 'w-full']">
                        {{ trans('portale.casa.cassetto.apri_posizione', { pagina: trans('portale.menu.posizione') }) }}
                        <ArrowRight class="size-3.5" aria-hidden="true" />
                    </Link>
                </div>
                <div v-else class="pb-5" />
            </template>
        </SheetContent>
    </Sheet>
</template>
