<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Check } from 'lucide-vue-next';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import CassettoDelGiorno from '@/components/portale/casa/CassettoDelGiorno.vue';
import PuntoVersamentoParziale from '@/components/portale/casa/PuntoVersamentoParziale.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { classiDelPuntoDellaRata, giornoCorto, indiceDiOggi, testoSottoLaRata } from '@/lib/portale/casa';
import { haLeParti } from '@/lib/portale/cassettoDelGiorno';
import { classiDellaLinea } from '@/lib/portale/lineaDelleRate';
import type { RataNelGrafico } from '@/types/portale';

defineOptions({
    name: 'LineaDelleRate',
});

const props = withDefaults(
    defineProps<{
        rate: RataNelGrafico[];
        oggi: string;
        /** Per la nota del cassetto: il credito e lo scaduto della persona nel palazzo, e il credito netto gestione per gestione (1554 (4)). */
        credito?: number;
        scaduto?: number;
        creditoNetto?: number | null;
        /** Da Casa, il pulsante del cassetto verso la pagina della posizione. */
        posizioneHref?: string | null;
    }>(),
    { credito: 0, scaduto: 0, creditoNetto: null, posizioneHref: null },
);

// Il punto aperto nel cassetto (decisione 1533 (5)): un clic sul punto lo apre, le frecce del cassetto passano agli altri giorni.
const aperto = ref<number | null>(null);

const CLASSE_APRIBILE =
    'cursor-pointer rounded-lg transition-colors hover:bg-muted/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';
// Il tratto verde del versato sul cerchio di una rata con un versamento parziale; le cifre le dice il cassetto.
const versamentiParziali = computed(() =>
    props.rate.map((rata) => {
        const versato = rata.versato ?? 0;
        if ((rata.stato !== 'scaduta' && rata.stato !== 'parziale' && rata.stato !== 'da_pagare') ||
            versato <= 0 || versato >= rata.importo) {
            return null;
        }

        return { tratto: `${versato} ${rata.importo - versato}` };
    }),
);

// In orizzontale solo se ogni giorno ha il suo spazio nella scheda, altrimenti in verticale come sul telefono (Coda 1212).
const { euro } = useCurrencyFormatter();
const disegno = computed(() => classiDellaLinea(props.rate.map((rata) => euro(rata.importo))));

const indiceOggi = computed(() => indiceDiOggi(props.rate));
const etichettaOggi = computed(() => trans('portale.casa.linea.oggi', { giorno: giornoCorto(props.oggi) }));

function posizioneOggi(indice: number): 'prima' | 'dopo' | null {
    if (indiceOggi.value < props.rate.length) {
        return indice === indiceOggi.value ? 'prima' : null;
    }

    return indice === props.rate.length - 1 ? 'dopo' : null;
}

function classeOrizzontaleOggi(indice: number, posizione: 'prima' | 'dopo'): string {
    if (posizione === 'dopo') {
        return 'right-0';
    }

    return indice === 0 ? 'left-0' : 'left-0 -translate-x-1/2';
}
</script>

<template>
    <div v-if="rate.length > 0" class="@container mt-5 border-t border-border/60 pt-5">
        <div
            data-linea="orizzontale"
            :class="['relative hidden pt-8', disegno.orizzontale]"
            :style="{ gridTemplateColumns: `repeat(${rate.length}, minmax(0, 1fr))` }"
        >
            <component
                :is="haLeParti(rata) ? 'button' : 'div'"
                v-for="(rata, indice) in rate"
                :key="`${rata.etichetta}-${indice}`"
                :type="haLeParti(rata) ? 'button' : undefined"
                data-rata
                :data-stato="rata.stato"
                :data-azione="haLeParti(rata) ? 'apri-giorno' : undefined"
                :aria-haspopup="haLeParti(rata) ? 'dialog' : undefined"
                :class="[
                    'relative flex flex-col items-center gap-0.5 px-1 pb-1 text-center text-xs text-muted-foreground',
                    haLeParti(rata) ? CLASSE_APRIBILE : '',
                ]"
                @click="haLeParti(rata) && (aperto = indice)"
            >
                <span
                    v-if="indice > 0 || posizioneOggi(indice) === 'prima'"
                    aria-hidden="true"
                    class="absolute top-[9px] right-1/2 left-0 h-0.5 bg-border"
                />
                <span
                    v-if="indice < rate.length - 1 || posizioneOggi(indice) === 'dopo'"
                    aria-hidden="true"
                    class="absolute top-[9px] right-0 left-1/2 h-0.5 bg-border"
                />

                <template v-if="posizioneOggi(indice) !== null">
                    <span
                        :data-oggi="posizioneOggi(indice)"
                        :class="[
                            'absolute -top-8 rounded-md border border-border bg-muted px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-foreground tabular-nums',
                            classeOrizzontaleOggi(indice, posizioneOggi(indice)!),
                        ]"
                    >
                        {{ etichettaOggi }}
                    </span>
                    <span
                        aria-hidden="true"
                        :class="[
                            'absolute -top-1 z-20 h-6 w-0.5 rounded-[1px] bg-slate-700 dark:bg-neutral-300',
                            classeOrizzontaleOggi(indice, posizioneOggi(indice)!),
                        ]"
                    />
                </template>

                <span
                    data-punto
                    :class="[
                        'relative z-10 mb-2 flex size-5 shrink-0 items-center justify-center rounded-full border-2',
                        classiDelPuntoDellaRata(rata.stato),
                    ]"
                >
                    <PuntoVersamentoParziale                        v-if="versamentiParziali[indice]"                        :importo="rata.importo"                        :tratto="versamentiParziali[indice]!.tratto"                    />
                    <Check
                        v-if="rata.stato === 'pagata' || rata.stato === 'credito'"
                        class="size-3"
                        :stroke-width="3"
                        aria-hidden="true"
                    />
                </span>

                <span class="text-[13px] font-semibold tabular-nums text-foreground">{{ rata.etichetta }}</span>
                <ImportoEuro :centesimi="rata.importo" />
                <!-- Sotto la rata solo il giorno e l'importo: lo stato lo dicono il cerchio e la legenda (Vincenzo, 18/12, decisione 1531); chi non vede lo schermo lo sente. -->
                <span data-campo="stato" class="sr-only">{{ testoSottoLaRata(rata) }}</span>
                <span v-if="haLeParti(rata)" class="sr-only">{{ trans('portale.casa.cassetto.apri_giorno', { giorno: rata.etichetta }) }}</span>
            </component>
        </div>

        <div data-linea="verticale" :class="disegno.verticale">
            <div
                v-for="(rata, indice) in rate"
                :key="`${rata.etichetta}-${indice}`"
                data-rata
                :data-stato="rata.stato"
                class="relative break-inside-avoid"
            >
                <div
                    v-if="posizioneOggi(indice) === 'prima'"
                    class="relative flex items-center gap-2.5 pb-3"
                >
                    <span
                        aria-hidden="true"
                        :class="[
                            'absolute left-[8px] w-0.5 bg-border',
                            indice > 0 ? 'top-0 bottom-0' : 'top-1/2 bottom-0',
                        ]"
                    />
                    <span
                        aria-hidden="true"
                        class="relative z-10 flex w-[18px] shrink-0 items-center justify-center"
                    >
                        <span class="h-0.5 w-3.5 rounded-[1px] bg-slate-700 dark:bg-neutral-300" />
                    </span>
                    <span data-oggi="prima" class="text-xs font-semibold text-slate-700 dark:text-neutral-300">
                        {{ etichettaOggi }}
                    </span>
                </div>

                <component
                    :is="haLeParti(rata) ? 'button' : 'div'"
                    :type="haLeParti(rata) ? 'button' : undefined"
                    :data-azione="haLeParti(rata) ? 'apri-giorno' : undefined"
                    :aria-haspopup="haLeParti(rata) ? 'dialog' : undefined"
                    :class="[
                        'relative grid w-full grid-cols-[18px_minmax(0,1fr)_auto] items-start gap-2.5 text-left text-[13px]',
                        indice < rate.length - 1 || posizioneOggi(indice) === 'dopo' ? 'pb-3.5' : '',
                        haLeParti(rata) ? CLASSE_APRIBILE : '',
                    ]"
                    @click="haLeParti(rata) && (aperto = indice)"
                >
                    <span
                        v-if="indice > 0 || posizioneOggi(indice) === 'prima'"
                        aria-hidden="true"
                        class="absolute top-0 left-[8px] h-[11px] w-0.5 bg-border"
                    />
                    <span
                        v-if="indice < rate.length - 1 || posizioneOggi(indice) === 'dopo'"
                        aria-hidden="true"
                        class="absolute top-[11px] bottom-0 left-[8px] w-0.5 bg-border"
                    />
                    <span
                        data-punto
                        :class="[
                            'relative z-10 mt-0.5 flex size-[18px] shrink-0 items-center justify-center rounded-full border-2',
                            classiDelPuntoDellaRata(rata.stato),
                        ]"
                    >
                        <PuntoVersamentoParziale                            v-if="versamentiParziali[indice]"                            :importo="rata.importo"                            :tratto="versamentiParziali[indice]!.tratto"                        />
                        <Check
                            v-if="rata.stato === 'pagata' || rata.stato === 'credito'"
                            class="size-[11px]"
                            :stroke-width="3"
                            aria-hidden="true"
                        />
                    </span>

                    <div class="min-w-0 text-foreground">
                        <span class="font-semibold tabular-nums">{{ rata.etichetta }}</span>
                        <span class="text-muted-foreground" aria-hidden="true"> · </span>
                        <ImportoEuro :centesimi="rata.importo" />
                    </div>

                    <span data-campo="stato" class="sr-only">{{ testoSottoLaRata(rata) }}</span>
                    <span v-if="haLeParti(rata)" class="sr-only">{{ trans('portale.casa.cassetto.apri_giorno', { giorno: rata.etichetta }) }}</span>
                </component>

                <div
                    v-if="posizioneOggi(indice) === 'dopo'"
                    class="relative flex items-center gap-2.5"
                >
                    <span aria-hidden="true" class="absolute top-0 left-[8px] h-1/2 w-0.5 bg-border" />
                    <span
                        aria-hidden="true"
                        class="relative z-10 flex w-[18px] shrink-0 items-center justify-center"
                    >
                        <span class="h-0.5 w-3.5 rounded-[1px] bg-slate-700 dark:bg-neutral-300" />
                    </span>
                    <span data-oggi="dopo" class="text-xs font-semibold text-slate-700 dark:text-neutral-300">
                        {{ etichettaOggi }}
                    </span>
                </div>
            </div>
        </div>

        <CassettoDelGiorno v-model:indice="aperto" :punti="rate" :credito="credito" :scaduto="scaduto" :credito-netto="creditoNetto" :posizione-href="posizioneHref" />
    </div>
</template>
