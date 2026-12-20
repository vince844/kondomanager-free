<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, reactive, ref, toRef, watch } from 'vue';
import { Head, Link, useRemember } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { ArrowRight, BookOpen, CalendarClock, CheckCircle2, ChevronDown, ChevronRight, ChevronUp, Clock, EyeOff, Folders, Mail, MapPin, Megaphone, Plus, Tags, Wallet } from 'lucide-vue-next';
import EventDetailsDialog from '@/components/eventi/EventDetailsDialog.vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import CardDaFare from '@/components/portale/casa/CardDaFare.vue';
import CassettoDellOrdineDelGiorno from '@/components/portale/casa/CassettoDellOrdineDelGiorno.vue';
import GuidaDellaCasa from '@/components/portale/casa/GuidaDellaCasa.vue';
import LinguetteDellaCasa from '@/components/portale/casa/LinguetteDellaCasa.vue';
import LegendaDelleRate from '@/components/portale/casa/LegendaDelleRate.vue';
import LineaDelleRate from '@/components/portale/casa/LineaDelleRate.vue';
import RigaDellaScheda from '@/components/portale/casa/RigaDellaScheda.vue';
import MenuDelPalazzo from '@/components/portale/casa/MenuDelPalazzo.vue';
import VuotoNellaScheda from '@/components/portale/VuotoNellaScheda.vue';
import { Badge } from '@/components/ui/badge';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import {
    allegatiDellaComunicazione,
    altre,
    anteprimaPuntiAssemblea,
    classiDelBadge,
    dettaglioSenzaDataIniziale,
    etichettaInvio,
    type LinguettaDellaCasa,
    linguettaIniziale,
    linguetteVisibili,
    primeTre,
    promemoriaDaFare,
    tonoDellaComunicazione,
    tonoDellaSegnalazione,
} from '@/lib/portale/casa';
import { useSceltaDelPalazzo } from '@/composables/useSceltaDelPalazzo';
import { pesoDelFile } from '@/lib/portale/bacheca';
import { etichettaStatoDocumento, etichettaTipoDocumento } from '@/lib/portale/documenti';
import { CLASSE_AZIONE_DEL_PIEDE, CLASSE_AZIONE_DEL_PIEDE_PIENA } from '@/lib/portale/elenco';
import { chiaveDelMotivo, giornoInItaliano } from '@/lib/portale/posizione';
import type { PaginaCasa, StatoDelDocumentoPortale, TipoDocumentoPortale } from '@/types/portale';

const props = defineProps<PaginaCasa>();

const guidaAperta = ref(false);
/** Il cassetto con tutto l'ordine del giorno, da «+ altri N punti» (decisione 1543). */
const ordineDelGiornoAperto = ref(false);
const mostraTutte = ref(false);
const promemoriaIdAperto = ref<number | null>(null);
const finestraRataAperta = ref(false);

function apriPromemoria(id: number): void {
    promemoriaIdAperto.value = id;
    finestraRataAperta.value = true;
}

const nomePalazzoScelto = computed<string | null>(() => {
    if (props.situazione?.nome) {
        return props.situazione.nome;
    }

    const trovato = props.palazzi.find((palazzo) => palazzo.id === props.scelto);

    return trovato?.nome ?? props.palazzi[0]?.nome ?? null;
});

function primaMaiuscola(testo: string | null): string | null {
    if (!testo) {
        return null;
    }

    return testo.charAt(0).toUpperCase() + testo.slice(1);
}

const primeTreDaFare = computed(() => primeTre(props.da_fare));
const altreDaFare = computed(() => altre(props.da_fare));
const daFareVisibili = computed(() =>
    mostraTutte.value ? [...primeTreDaFare.value, ...altreDaFare.value] : primeTreDaFare.value,
);

// La scheda in basso (tappa 14, Casa G): si apre sulla prima linguetta che ha un numero, con tutti a zero sulla «Bacheca» (scelta D2).
// La linguetta aperta sta nella cronologia del browser (`useRemember` di Inertia, decisione 1531): tornando indietro da una comunicazione
// o da una segnalazione si ritrova la linguetta di prima. Un altro condominio è un'altra Casa: la scheda riparte dalla prima con un numero.
interface SchedaRicordata {
    linguetta: LinguettaDellaCasa | null;
    palazzo: number | null;
}
const scheda = useRemember(
    reactive<SchedaRicordata>({ linguetta: linguettaIniziale(props.linguette), palazzo: props.scelto }),
    'portale:casa:linguetta',
) as SchedaRicordata;

function ripartiDallaPrima(): void {
    scheda.linguetta = linguettaIniziale(props.linguette);
    scheda.palazzo = props.scelto;
}

if (scheda.palazzo !== props.scelto || (scheda.linguetta !== null && !linguetteVisibili(props.linguette).includes(scheda.linguetta))) {
    ripartiDallaPrima();
}

const linguettaAperta = toRef(scheda, 'linguetta');

watch(() => props.scelto, ripartiDallaPrima);

/**
 * I pulsanti della testa della scheda a linguette («Tutte le comunicazioni», «Apri l'agenda», «Nuova segnalazione»): alti 28 px come i pulsanti dentro le
 * schede degli elenchi (`CLASSE_AZIONE_DEL_PIEDE`), perché stanno dentro la scheda; «Guida» e la riga in alto della pagina restano a 30 (decisione 1547 (5)).
 */
const CLASSE_PULSANTE = `${CLASSE_AZIONE_DEL_PIEDE} justify-center whitespace-nowrap`;
const CLASSE_PULSANTE_PRIMARIO = `${CLASSE_AZIONE_DEL_PIEDE_PIENA} justify-center`;

const quantiFattiSituazione = computed(() => 2 + (props.ultimo_versamento ? 1 : 0));

// Con «I condòmini vedono la loro posizione» spento la Casa non parla delle rate: solo delle assemblee.
const testoNienteDaFare = computed(() => {
    if (props.situazione?.motivo !== 'spenta') {
        return 'portale.casa.da_fare.niente_testo';
    }

    return props.prossima_assemblea
        ? 'portale.casa.da_fare.niente_testo_spenta_assemblea'
        : 'portale.casa.da_fare.niente_testo_spenta';
});

const dettagliAssemblea = computed<string[]>(() =>
    (props.prossima_assemblea?.dettaglio ?? '')
        .split(' · ')
        .map((parte) => parte.trim())
        .filter((parte) => parte.length > 0),
);

const anteprimaOdgAssemblea = computed(() =>
    anteprimaPuntiAssemblea(
        props.prossima_assemblea?.punti_anteprima,
        props.prossima_assemblea?.altri_punti,
    ),
);

function tonoDellaDelega(stato: string): 'positivo' | 'critico' | null {
    if (stato === 'data') {
        return 'positivo';
    }
    if (stato === 'non_accettata') {
        return 'critico';
    }

    return null;
}

const promemoriaAperto = computed(() => promemoriaDaFare(props.da_fare, promemoriaIdAperto.value));

// Il cambio di palazzo dal menu, col precaricamento di Inertia: lo stesso della posizione e dei documenti (`useSceltaDelPalazzo`).
const { cambiaPalazzo, preparaPalazzo } = useSceltaDelPalazzo('user.dashboard');

/**
 * «PDF · 23 KB» nel badge del documento; senza il peso (un file di cui il server non sa la dimensione) solo «PDF». Un tuo documento non ancora uscito
 * dice invece «Da approvare» o «Bozza», come nella pagina dei documenti (19/12/2026).
 */
function badgeDelDocumento(documento: { tipo?: TipoDocumentoPortale; peso?: number; stato?: StatoDelDocumentoPortale | null }): string | null {
    const stato = etichettaStatoDocumento(documento.stato);
    if (stato) {
        return stato;
    }
    if (!documento.tipo) {
        return null;
    }

    return documento.peso ? `${etichettaTipoDocumento(documento.tipo)} · ${pesoDelFile(documento.peso)}` : etichettaTipoDocumento(documento.tipo);
}

function giornoCorto(data: string | null | undefined): string {
    const estesa = giornoInItaliano(data);

    return estesa.length >= 5 ? estesa.slice(0, 5) : estesa;
}
</script>

<template>
    <Head :title="trans('portale.casa.titolo')" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="nomePalazzoScelto">

        <AvvisoDelPortale />

        <div class="flex flex-col gap-6">
            <!-- La riga in alto (decisione 1526, forma R1, e 1534): come la barra della dashboard dello studio, senza titolo a video, le schede
                 delle cose da fare parlano da sole. A destra il menu del palazzo (con più palazzi) e «Guida»; il titolo e il numero restano per chi
                 non vede lo schermo. Il nome del palazzo scelto è nel pulsante del menu e, sul telefono, nella barra in alto. -->
            <section data-riga="da-fare">
                <h1 class="sr-only">{{ trans('portale.casa.titolo') }}</h1>
                <div
                    data-riga="intestazione"
                    class="mb-3 flex min-h-[30px] flex-wrap items-center justify-end gap-x-3 gap-y-2.5"
                >
                    <div data-testa-da-fare class="sr-only">
                        <h2>{{ trans('portale.casa.da_fare.titolo') }}</h2>
                        <span v-if="da_fare.length > 0" data-campo="quante">{{ transChoice('portale.casa.da_fare.quante', da_fare.length) }}</span>
                    </div>
                    <div class="flex w-full flex-wrap items-center justify-end gap-2 sm:w-auto">
                        <div v-if="palazzi.length > 1" class="order-first w-full sm:order-none sm:w-auto">
                            <MenuDelPalazzo :palazzi="palazzi" :scelto="scelto" @scelto="cambiaPalazzo" @prepara="preparaPalazzo" />
                        </div>
                        <button
                            type="button"
                            data-azione="guida"
                            class="inline-flex h-8 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-primary bg-primary px-2.5 text-xs font-semibold text-primary-foreground whitespace-nowrap shadow-2xs transition-colors hover:bg-primary/90 sm:h-[30px]"
                            @click="guidaAperta = true"
                        >
                            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ trans('portale.guida.pulsante') }}</span>
                        </button>
                    </div>
                </div>

                <div v-if="da_fare.length > 0" class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <CardDaFare
                        v-for="cosa in daFareVisibili"
                        :key="cosa.id"
                        :cosa="cosa"
                        @promemoria="apriPromemoria"
                    />
                </div>

                <div v-else data-campo="niente-da-fare" class="flex rounded-xl border border-border bg-card">
                    <VuotoNellaScheda
                        :icona="CheckCircle2"
                        :titolo="trans('portale.casa.da_fare.niente_adesso')"
                        :testo="trans(testoNienteDaFare)"
                    />
                </div>
                <!-- Con più di tre cose, le altre si aprono qui sotto, come le rate di «Da pagare adesso» (decisione 1534, variante A). -->
                <button
                    v-if="altreDaFare.length > 0"
                    type="button"
                    data-azione="mostra-tutte"
                    :aria-expanded="mostraTutte ? 'true' : 'false'"
                    class="mt-3 flex h-9 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-neutral-300 bg-card text-[13px] font-medium text-muted-foreground shadow-2xs transition-colors hover:bg-muted/40 hover:text-foreground dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="mostraTutte = !mostraTutte"
                >
                    {{ mostraTutte ? trans('portale.casa.da_fare.mostra_meno') : transChoice('portale.casa.da_fare.altre', altreDaFare.length) }}
                    <component :is="mostraTutte ? ChevronUp : ChevronDown" class="size-3.5" aria-hidden="true" />
                </button>
            </section>


            <section data-riga="situazione" class="grid grid-cols-1 gap-4 md:grid-cols-5">
                <div
                    v-if="situazione"
                    data-riquadro="situazione"
                    :class="[
                        'flex h-full min-w-0 flex-col rounded-xl border border-border bg-card',
                        prossima_assemblea ? 'md:col-span-3' : 'md:col-span-5',
                    ]"
                >
                    <div class="flex items-start justify-between gap-3 border-b border-border/60 px-[18px] py-3.5">
                        <div class="min-w-0">
                            <h3 class="text-[15px] font-semibold text-foreground">
                                {{ trans('portale.casa.situazione.titolo') }}
                            </h3>
                            <p
                                v-if="situazione.disponibile && situazione.riepilogo"
                                class="mt-0.5 text-[13px] text-muted-foreground"
                            >
                                {{ trans('portale.casa.situazione.descrizione', { palazzo: situazione.nome }) }}
                            </p>
                        </div>
                        <Badge
                            v-if="situazione.disponibile && situazione.riepilogo"
                            variant="outline"
                            :class="[
                                'rounded-md px-2 font-medium whitespace-nowrap',
                                classiDelBadge(
                                    situazione.riepilogo.in_regola && situazione.riepilogo.da_pagare === 0
                                        ? 'positivo'
                                        : 'attenzione',
                                ),
                            ]"
                        >
                            {{
                                situazione.riepilogo.in_regola && situazione.riepilogo.da_pagare === 0
                                    ? trans('portale.riepilogo.in_regola')
                                    : trans('portale.stati.da_pagare')
                            }}
                        </Badge>
                        <Badge
                            v-else-if="situazione.motivo"
                            variant="outline"
                            class="rounded-md border-border bg-muted px-2 font-medium text-muted-foreground whitespace-nowrap"
                        >
                            {{
                                situazione.motivo === 'spenta'
                                    ? trans('portale.persona.sicurezza.non_attiva')
                                    : trans('portale.riepilogo.nessuna_rata')
                            }}
                        </Badge>
                    </div>

                    <div class="flex-1 px-[18px] py-3.5">
                        <div v-if="situazione.disponibile && situazione.riepilogo">
                            <div
                                :class="[
                                    'flex flex-col gap-4',
                                    !(prossima_assemblea && quantiFattiSituazione >= 3) &&
                                        'lg:flex-row lg:items-center lg:justify-between lg:gap-6',
                                ]"
                            >
                                <div class="min-w-0">
                                    <div
                                        data-campo="da-pagare"
                                        :class="[
                                            'text-[30px] leading-tight font-bold tracking-tight tabular-nums',
                                            situazione.riepilogo.da_pagare === 0
                                                ? 'text-muted-foreground'
                                                : 'text-foreground',
                                        ]"
                                    >
                                        <ImportoEuro :centesimi="situazione.riepilogo.da_pagare" />
                                    </div>
                                    <div class="mt-1 text-[13px] text-muted-foreground">
                                        {{
                                            situazione.riepilogo.da_pagare === 0
                                                ? trans('portale.casa.situazione.niente_da_pagare')
                                                : trans('portale.casa.situazione.da_pagare', { anno: anno ?? '' })
                                        }}
                                    </div>
                                </div>

                                <div
                                    data-fatti
                                    :class="[
                                        'grid gap-y-2.5 lg:w-fit lg:shrink-0',
                                        quantiFattiSituazione === 3
                                            ? 'grid-cols-2 sm:grid-cols-3'
                                            : quantiFattiSituazione === 2
                                              ? 'grid-cols-2'
                                              : 'grid-cols-1',
                                    ]"
                                >
                                    <div
                                        data-campo="prossima-rata"
                                        :class="[
                                            'min-w-0 py-0.5',
                                            quantiFattiSituazione > 1 ? 'pr-4 sm:pr-5' : '',
                                        ]"
                                    >
                                        <div class="text-xs whitespace-nowrap text-muted-foreground">
                                            {{ trans('portale.casa.situazione.prossima_rata') }}
                                        </div>
                                        <div
                                            v-if="!situazione.riepilogo.prossima_rata"
                                            class="mt-0.5 text-sm font-medium whitespace-nowrap text-muted-foreground"
                                        >
                                            {{ trans('portale.riepilogo.nessuna_rata') }}
                                        </div>
                                        <div
                                            v-else-if="!situazione.riepilogo.prossima_rata.emessa"
                                            class="mt-0.5 text-sm font-medium whitespace-nowrap text-muted-foreground"
                                        >
                                            {{ trans('portale.riepilogo.non_ancora_richiesta') }}
                                        </div>
                                        <div v-else class="mt-0.5 text-sm font-semibold whitespace-nowrap text-foreground tabular-nums">
                                            <template v-if="situazione.riepilogo.prossima_rata.scadenza">
                                                {{
                                                    situazione.riepilogo.prossima_rata.scaduta
                                                        ? trans('portale.riepilogo.scaduta_dal', {
                                                              giorno: giornoCorto(situazione.riepilogo.prossima_rata.scadenza),
                                                          })
                                                        : giornoCorto(situazione.riepilogo.prossima_rata.scadenza)
                                                }}
                                                ·
                                            </template>
                                            <ImportoEuro :centesimi="situazione.riepilogo.prossima_rata.importo" />
                                        </div>
                                    </div>

                                    <div
                                        v-if="ultimo_versamento"
                                        data-campo="ultimo-versamento"
                                        class="min-w-0 border-l border-border/60 py-0.5 pl-4 sm:pr-5 sm:pl-5"
                                    >
                                        <div class="text-xs whitespace-nowrap text-muted-foreground">
                                            {{ trans('portale.casa.situazione.ultimo_versamento') }}
                                        </div>
                                        <div class="mt-0.5 text-sm font-semibold whitespace-nowrap text-foreground tabular-nums">
                                            {{ giornoCorto(ultimo_versamento.giorno) }} ·
                                            <ImportoEuro :centesimi="ultimo_versamento.importo" />
                                        </div>
                                    </div>

                                    <div
                                        data-campo="credito"
                                        :class="[
                                            'min-w-0 py-0.5',
                                            ultimo_versamento
                                                ? 'sm:border-l sm:border-border/60 sm:pl-5'
                                                : 'border-l border-border/60 pl-4 sm:pl-5',
                                        ]"
                                    >
                                        <div class="text-xs whitespace-nowrap text-muted-foreground">
                                            {{ trans('portale.casa.situazione.credito') }}
                                        </div>
                                        <div
                                            :class="[
                                                'mt-0.5 text-sm font-semibold whitespace-nowrap tabular-nums',
                                                situazione.riepilogo.credito === 0
                                                    ? 'text-muted-foreground'
                                                    : 'text-foreground',
                                            ]"
                                        >
                                            <ImportoEuro :centesimi="situazione.riepilogo.credito" />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <LineaDelleRate
                                :rate="rate_grafico"
                                :oggi="oggi"
                                :credito="situazione.riepilogo.credito"
                                :scaduto="situazione.riepilogo.scaduto"
                                :credito-netto="situazione.riepilogo.credito_netto ?? null"
                                :posizione-href="scelto ? route('user.posizione', { condominio: scelto }) : route('user.posizione')"
                            />
                        </div>

                        <div
                            v-else-if="situazione.motivo"
                            class="flex h-full min-h-[132px] flex-col items-center justify-center px-4 py-6 text-center"
                        >
                            <div
                                class="mb-2.5 flex size-10 items-center justify-center rounded-full border border-border bg-muted text-muted-foreground"
                            >
                                <EyeOff v-if="situazione.motivo === 'spenta'" class="size-4" />
                                <Wallet v-else class="size-4" />
                            </div>
                            <p class="max-w-md text-sm font-medium text-foreground">
                                {{ trans(chiaveDelMotivo(situazione.motivo)) }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="situazione.disponibile && situazione.riepilogo"
                        class="mt-auto flex flex-col gap-2.5 border-t border-border/60 px-[18px] py-2.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <!-- La legenda comune con la pagina della posizione (scelta D8 della tappa 14). -->
                        <LegendaDelleRate :rate="rate_grafico" />
                        <Link prefetch
                            :href="
                                palazzi.length > 1 && scelto !== null
                                    ? route('user.posizione', { condominio: scelto })
                                    : route('user.posizione')
                            "
                            data-azione="apri-posizione"
                            class="inline-flex h-8 w-full shrink-0 items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground whitespace-nowrap shadow-2xs transition-colors hover:bg-muted/60 sm:ml-auto sm:h-7 sm:w-auto dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                        >
                            {{ trans('portale.casa.situazione.apri') }}
                        </Link>
                    </div>
                </div>

                <div
                    v-if="prossima_assemblea"
                    data-riquadro="prossima-assemblea"
                    class="flex h-full min-w-0 flex-col rounded-xl border border-border bg-card md:col-span-2"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-border/60 px-[18px] py-3.5">
                        <div class="min-w-0">
                            <h3 class="text-[15px] font-semibold text-foreground">
                                {{ trans('portale.casa.assemblea.titolo') }}
                            </h3>
                            <p
                                v-if="prossima_assemblea.giorni_mancanti !== undefined && prossima_assemblea.giorni_mancanti !== null && prossima_assemblea.giorni_mancanti >= 0"
                                class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ transChoice('portale.casa.assemblea.tra_giorni', prossima_assemblea.giorni_mancanti) }}
                            </p>
                        </div>
                        <Badge
                            variant="outline"
                            :class="['shrink-0 rounded-md px-2 font-medium whitespace-nowrap', classiDelBadge('assemblea')]"
                        >
                            {{ trans('portale.casa.assemblea.convocata') }}
                        </Badge>
                    </div>

                    <div class="flex flex-1 flex-col justify-between gap-4 px-[18px] py-4">
                        <div class="space-y-3.5">
                            <div class="flex items-start gap-3.5">
                                <div
                                    data-data
                                    class="flex w-11 shrink-0 flex-col items-center justify-center rounded-lg border border-border bg-card py-1 text-center leading-tight tabular-nums"
                                >
                                    <span class="text-base font-bold text-foreground">{{ prossima_assemblea.giorno }}</span>
                                    <span class="text-xs text-muted-foreground">{{ prossima_assemblea.mese.toLowerCase() }}</span>
                                    <span class="sr-only">{{ prossima_assemblea.settimana }}</span>
                                </div>

                                <div class="min-w-0">
                                    <h4 class="text-[15px] leading-snug font-semibold text-foreground">
                                        {{ prossima_assemblea.tipo }}
                                    </h4>
                                    <div
                                        v-if="dettagliAssemblea.length > 0"
                                        class="mt-1.5 space-y-1 text-[13px] text-muted-foreground"
                                    >
                                        <div
                                            v-for="(riga, indice) in dettagliAssemblea"
                                            :key="indice"
                                            class="flex items-center gap-1.5"
                                        >
                                            <Clock v-if="indice === 0" class="size-3.5 shrink-0" aria-hidden="true" />
                                            <MapPin v-else class="size-3.5 shrink-0" aria-hidden="true" />
                                            <span>{{ indice > 0 ? primaMaiuscola(riga) : riga }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="anteprimaOdgAssemblea.visibili.length > 0"
                                data-anteprima-odg
                                class="rounded-lg border border-border/60 bg-muted/25 px-3.5 py-2.5"
                            >
                                <div class="text-xs font-medium text-muted-foreground">
                                    {{ trans('portale.casa.assemblea.punti') }}
                                </div>
                                <ol class="mt-1.5 space-y-1 text-[13px] text-foreground">
                                    <li
                                        v-for="punto in anteprimaOdgAssemblea.visibili"
                                        :key="punto.numero"
                                        class="flex items-baseline gap-2"
                                    >
                                        <span class="shrink-0 text-xs font-semibold text-muted-foreground tabular-nums">
                                            {{ punto.numero }}.
                                        </span>
                                        <span class="min-w-0 truncate">{{ punto.titolo }}</span>
                                    </li>
                                </ol>
                                <button
                                    v-if="anteprimaOdgAssemblea.altri > 0"
                                    type="button"
                                    data-azione="apri-ordine-del-giorno"
                                    aria-haspopup="dialog"
                                    class="mt-1.5 inline-flex cursor-pointer items-center gap-0.5 rounded-sm text-xs font-medium text-foreground tabular-nums underline decoration-border underline-offset-[3px] transition-colors hover:decoration-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                                    @click="ordineDelGiornoAperto = true"
                                >
                                    {{ transChoice('portale.casa.assemblea.altri_punti', anteprimaOdgAssemblea.altri) }}
                                    <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <div data-fatti class="grid grid-cols-2 gap-3 border-t border-border/60 pt-3.5 sm:gap-0">
                            <div
                                data-fatto="punti"
                                :class="[
                                    'min-w-0 sm:py-0.5 sm:pr-4',
                                    prossima_assemblea.delega === null ? 'col-span-2' : '',
                                ]"
                            >
                                <div class="text-xs text-muted-foreground">
                                    {{ trans('portale.casa.assemblea.punti') }}
                                </div>
                                <div class="mt-1 text-sm font-semibold text-foreground">
                                    {{ prossima_assemblea.punti }}
                                </div>
                            </div>
                            <div
                                v-if="prossima_assemblea.delega !== null"
                                data-fatto="delega"
                                class="min-w-0 sm:border-l sm:border-border/60 sm:py-0.5 sm:pl-4"
                            >
                                <div class="text-xs text-muted-foreground">
                                    {{ trans('portale.casa.assemblea.la_tua_delega') }}
                                </div>
                                <div class="mt-1">
                                    <Badge
                                        v-if="tonoDellaDelega(prossima_assemblea.delega)"
                                        variant="outline"
                                        :class="[
                                            'rounded-md px-2 font-semibold whitespace-nowrap',
                                            classiDelBadge(tonoDellaDelega(prossima_assemblea.delega)!),
                                        ]"
                                    >
                                        {{ trans(`portale.casa.assemblea.delega_${prossima_assemblea.delega}`) }}
                                    </Badge>
                                    <span v-else class="text-sm font-medium text-muted-foreground">
                                        {{ trans(`portale.casa.assemblea.delega_${prossima_assemblea.delega}`) }}
                                    </span>
                                    <p
                                        v-if="prossima_assemblea.delega === 'data' && prossima_assemblea.delega_delegato"
                                        class="mt-1 truncate text-xs text-muted-foreground"
                                    >
                                        {{ trans('portale.casa.assemblea.delega_a', { nome: prossima_assemblea.delega_delegato }) }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="prossima_assemblea.convocazione || prossima_assemblea.delega_href || prossima_assemblea.href"
                        data-riga="convocazione"
                        class="mt-auto flex flex-col gap-2 border-t border-border/60 px-[18px] py-2.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-x-3"
                    >
                        <!-- Su una riga con i pulsanti, con il testo corto del server (decisione 1543); se la scheda è stretta i pulsanti vanno sotto, il testo resta intero. -->
                        <span
                            v-if="prossima_assemblea.convocazione"
                            data-campo="convocazione"
                            class="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground sm:whitespace-nowrap"
                        >
                            <Mail class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ prossima_assemblea.convocazione }}</span>
                        </span>
                        <div class="flex flex-col-reverse gap-2 sm:ml-auto sm:flex-row sm:items-center">
                            <Link
                                v-if="prossima_assemblea.delega_href"
                                :href="prossima_assemblea.delega_href"
                                class="inline-flex h-8 w-full items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground whitespace-nowrap shadow-2xs transition-colors hover:bg-muted/60 sm:h-[30px] sm:w-auto dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            >
                                {{ trans('portale.casa.assemblea.dai_la_delega') }}
                            </Link>
                            <Link
                                v-if="prossima_assemblea.href"
                                :href="prossima_assemblea.href"
                                class="inline-flex h-8 w-full items-center justify-center rounded-lg border border-primary bg-primary px-2.5 text-xs font-semibold text-primary-foreground whitespace-nowrap shadow-2xs transition-colors hover:bg-primary/90 sm:h-[30px] sm:w-auto"
                            >
                                {{ trans('portale.casa.assemblea.apri') }}
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="linguettaAperta !== null" data-riga="linguette">
                <LinguetteDellaCasa v-model:aperta="linguettaAperta" :numeri="linguette">
                    <!-- In alto a destra, come «Vedi tutto» nella scheda dello studio (decisione 1531): in fondo nessuno li vedeva. -->
                    <template #azioni="{ aperta }">
                        <Link v-if="aperta === 'bacheca'" prefetch data-azione="tutte-le-comunicazioni" :href="route('user.comunicazioni.index')" :class="CLASSE_PULSANTE">
                            <span>{{ trans('portale.casa.linguette.tutte_le_comunicazioni') }}</span>
                            <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                        </Link>
                        <template v-else-if="aperta === 'segnalazioni'">
                            <Link prefetch data-azione="tutte-le-segnalazioni" :href="route('user.segnalazioni.index')" :class="CLASSE_PULSANTE">
                                <span>{{ trans('portale.casa.linguette.vedi_tutte') }}</span>
                                <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                            </Link>
                            <Link prefetch data-azione="nuova-segnalazione" :href="route('user.segnalazioni.create')" :class="CLASSE_PULSANTE_PRIMARIO">
                                <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ trans('portale.casa.segnalazioni.nuova_segnalazione') }}</span>
                            </Link>
                        </template>
                        <Link v-else-if="aperta === 'agenda'" prefetch data-azione="apri-agenda" :href="route('user.eventi.index')" :class="CLASSE_PULSANTE">
                            <span>{{ trans('portale.casa.vuoti.apri_agenda') }}</span>
                            <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                        </Link>
                        <Link v-else-if="aperta === 'documenti'" prefetch data-azione="tutti-i-documenti" :href="route('user.categorie-documenti.index')" :class="CLASSE_PULSANTE">
                            <span>{{ trans('portale.casa.documenti.tutti') }}</span>
                            <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                        </Link>
                    </template>

                    <template #bacheca>
                        <template v-if="bacheca && bacheca.length > 0">
                            <!-- Le righe come nelle «Attività recenti» dello studio (decisione 1528). -->
                            <div class="flex flex-col divide-y divide-border/60">
                                <RigaDellaScheda
                                    v-for="comunicazione in bacheca.slice(0, 5)"
                                    :key="comunicazione.id"
                                    :data-comunicazione="comunicazione.id"
                                    :icona="Megaphone"
                                    :titolo="comunicazione.titolo"
                                    :badge="trans(`portale.casa.bacheca.${comunicazione.stato}`)"
                                    :tono="tonoDellaComunicazione(comunicazione.stato)"
                                    :dettagli="[
                                        etichettaInvio(comunicazione.mittente, comunicazione.giorno, oggi, comunicazione.data),
                                        allegatiDellaComunicazione(comunicazione) > 0
                                            ? transChoice('portale.bacheca.allegati', allegatiDellaComunicazione(comunicazione))
                                            : null,
                                    ]"
                                    :href="comunicazione.href"
                                    :precarica="false"
                                />
                            </div>
                        </template>
                        <VuotoNellaScheda
                            v-else
                            data-vuoto="bacheca"
                            :icona="Megaphone"
                            :titolo="trans('portale.casa.linguette.vuoti.bacheca.titolo')"
                            :testo="trans('portale.casa.linguette.vuoti.bacheca.testo')"
                        />
                    </template>

                    <template #segnalazioni>
                        <template v-if="segnalazioni && segnalazioni.length > 0">
                            <div class="flex flex-col divide-y divide-border/60">
                                <RigaDellaScheda
                                    v-for="segnalazione in segnalazioni.slice(0, 5)"
                                    :key="segnalazione.id"
                                    :data-segnalazione="segnalazione.id"
                                    :icona="Tags"
                                    :titolo="segnalazione.titolo"
                                    :badge="trans(`portale.casa.segnalazioni.${segnalazione.stato}`)"
                                    :tono="tonoDellaSegnalazione(segnalazione.stato)"
                                    :dettagli="[
                                        segnalazione.mittente || segnalazione.giorno ? etichettaInvio(segnalazione.mittente, segnalazione.giorno, oggi) : null,
                                        segnalazione.giorno ? dettaglioSenzaDataIniziale(segnalazione.dettaglio) : segnalazione.dettaglio,
                                    ]"
                                    :href="segnalazione.href"
                                />
                            </div>
                        </template>
                        <VuotoNellaScheda
                            v-else
                            data-vuoto="segnalazioni"
                            :icona="Tags"
                            :titolo="trans('portale.casa.linguette.vuoti.segnalazioni.titolo')"
                            :testo="trans('portale.casa.linguette.vuoti.segnalazioni.testo')"
                        />
                    </template>

                    <template #agenda>
                        <template v-if="agenda && agenda.length > 0">
                            <div class="flex flex-col divide-y divide-border/60">
                                <RigaDellaScheda
                                    v-for="evento in agenda.slice(0, 4)"
                                    :key="evento.id"
                                    :data-data-agenda="evento.id"
                                    :icona="CalendarClock"
                                    :titolo="evento.titolo"
                                    :badge="evento.data ? giornoInItaliano(evento.data) : `${evento.giorno} ${evento.mese}`"
                                    :dettagli="[evento.dettaglio]"
                                    :href="evento.href"
                                />
                            </div>
                        </template>
                        <VuotoNellaScheda
                            v-else
                            data-vuoto="agenda"
                            :icona="CalendarClock"
                            :titolo="trans('portale.casa.linguette.vuoti.agenda.titolo')"
                            :testo="trans('portale.casa.linguette.vuoti.agenda.testo')"
                        />
                    </template>

                    <template #documenti>
                        <template v-if="documenti && documenti.length > 0">
                            <div class="flex flex-col divide-y divide-border/60">
                                <RigaDellaScheda
                                    v-for="documento in documenti.slice(0, 4)"
                                    :key="documento.id"
                                    :data-documento="documento.id"
                                    :icona="Folders"
                                    :titolo="documento.nome"
                                    :badge="badgeDelDocumento(documento)"
                                    :dettagli="documento.cartella !== undefined ? [documento.cartella, giornoInItaliano(documento.caricato_il)] : [documento.dettaglio]"
                                    :href="documento.href"
                                    scarica
                                />
                            </div>
                        </template>
                        <VuotoNellaScheda
                            v-else
                            data-vuoto="documenti"
                            :icona="Folders"
                            :titolo="trans('portale.casa.linguette.vuoti.documenti.titolo')"
                            :testo="trans('portale.casa.linguette.vuoti.documenti.testo')"
                        />
                    </template>
                </LinguetteDellaCasa>
            </section>
        </div>

        <EventDetailsDialog
            v-if="promemoriaAperto !== null"
            :is-open="finestraRataAperta"
            :evento="promemoriaAperto"
            portale
            @close="finestraRataAperta = false"
        />

        <GuidaDellaCasa :open="guidaAperta" @update:open="guidaAperta = $event" />
        <CassettoDellOrdineDelGiorno
            v-if="prossima_assemblea"
            :open="ordineDelGiornoAperto"
            :tipo="prossima_assemblea.tipo"
            :quando="prossima_assemblea.quando"
            :punti="prossima_assemblea.punti_anteprima ?? []"
            :href="prossima_assemblea.href"
            @update:open="ordineDelGiornoAperto = $event"
        />
    </PortaleLayout>
</template>
