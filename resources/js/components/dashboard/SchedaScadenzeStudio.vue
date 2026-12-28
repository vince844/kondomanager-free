<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, reactive, toRefs } from 'vue';
import { router, useRemember } from '@inertiajs/vue3';
import { ArrowRight, CalendarClock, Clock, ReceiptText, Search } from 'lucide-vue-next';
import {
    etichettaDeltaScadenza,
    etichettaTipoScadenza,
    filtraVociScadenze,
    formatGiornoMese,
    matchOrizzonteScadenza,
    type DatiScadenzeStudio,
    type FiltroTipoScadenza,
    type OrizzonteScadenza,
    type VoceScadenzaStudio,
} from '@/lib/dashboard/scadenzeMonitoraggio';
import BadgeElenco from '@/components/BadgeElenco.vue';
import AttesaDellaScheda from '@/components/dashboard/AttesaDellaScheda.vue';
import { formatEuroCents } from '@/lib/dashboard/statisticheStudio';
import { useSpazioTenuto } from '@/composables/useSpazioTenuto';
import { BARRA_SCHEDE, classiNumeroScheda, classiScheda } from '@/lib/dashboard/barraSchede';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

const props = defineProps<{
    scadenze?: DatiScadenzeStudio;
}>();

// I filtri, le righe mostrate e lo spazio tenuto sotto la card stanno nella cronologia del browser (`useRemember` di Inertia): tornando indietro da
// una fattura, da una delega o dall'agenda si ritrova la scheda com'era, e Inertia la rimette allo stesso punto della pagina.
interface FiltriScadenze {
    orizzonte: OrizzonteScadenza;
    categoria: FiltroTipoScadenza;
    limiteVisibili: number;
    spazio: number;
}
const filtri = useRemember(
    reactive<FiltriScadenze>({ orizzonte: 'tutte', categoria: 'tutte', limiteVisibili: 15, spazio: 0 }),
    'dashboard:scadenze',
) as FiltriScadenze;
const { orizzonte, categoria, limiteVisibili, spazio: spazioRicordato } = toRefs(filtri);

const voci = computed(() => props.scadenze?.voci ?? []);

const vociNelOrizzonte = computed(() =>
    voci.value.filter((v) => matchOrizzonteScadenza(v, orizzonte.value)),
);

const vociFiltrate = computed(() =>
    filtraVociScadenze(voci.value, orizzonte.value, categoria.value),
);

// «Tutte» in due gruppi (decisione 1055): in cima le scadute, le prime tre e «e altre N scadute», sotto quelle in arrivo con le loro 15 e
// «Mostra altre». Le scadute, che sono molte, non coprono più gli altri tipi. Con un periodo scelto resta un elenco solo.
const SCADUTE_IN_TUTTE = 3;

interface GruppoScadenze {
    chiave: 'scadute' | 'in_arrivo' | 'elenco';
    titolo: string | null;
    totale: number;
    voci: VoceScadenzaStudio[];
    altre: number;
}

const gruppi = computed<GruppoScadenze[]>(() => {
    const scadute = vociFiltrate.value.filter((v) => v.orizzonte === 'scadute');
    const inArrivo = vociFiltrate.value.filter((v) => v.orizzonte !== 'scadute');
    const tutti: GruppoScadenze[] =
        orizzonte.value !== 'tutte'
            ? [{ chiave: 'elenco', titolo: null, totale: vociFiltrate.value.length, voci: vociFiltrate.value.slice(0, limiteVisibili.value), altre: 0 }]
            : [
                  { chiave: 'scadute', titolo: 'Scadute', totale: scadute.length, voci: scadute.slice(0, SCADUTE_IN_TUTTE), altre: Math.max(0, scadute.length - SCADUTE_IN_TUTTE) },
                  { chiave: 'in_arrivo', titolo: 'In arrivo nei prossimi 30 giorni', totale: inArrivo.length, voci: inArrivo.slice(0, limiteVisibili.value), altre: 0 },
              ];

    // Un gruppo vuoto non si mostra; senza gruppi c'è lo stato vuoto.
    return tutti.filter((g) => g.totale > 0);
});

// Quelle che «Mostra altre» aggiunge: dell'elenco solo, o del gruppo «In arrivo».
const rimanenti = computed(() => {
    const elenco = gruppi.value.find((g) => g.chiave !== 'scadute');

    return elenco ? elenco.totale - elenco.voci.length : 0;
});

const conteggiOrizzonte = computed(() => ({
    tutte: voci.value.length,
    scadute: voci.value.filter((v) => v.orizzonte === 'scadute').length,
    '7gg': voci.value.filter((v) => v.orizzonte === '7gg').length,
    '30gg': voci.value.filter((v) => v.orizzonte !== 'scadute').length,
}));

const categorieTab = computed(() => {
    const base = vociNelOrizzonte.value;

    return [
        { key: 'tutte' as const, label: 'Tutte', count: base.length },
        { key: 'fornitori' as const, label: 'Fornitori', count: base.filter((v) => v.tipo === 'fornitori').length },
        { key: 'f24' as const, label: 'F24', count: base.filter((v) => v.tipo === 'f24').length },
        { key: 'rate' as const, label: 'Rate', count: base.filter((v) => v.tipo === 'rate').length },
        { key: 'assemblee' as const, label: 'Assemblee', count: base.filter((v) => v.tipo === 'assemblee').length },
        { key: 'agenda' as const, label: 'Agenda', count: base.filter((v) => v.tipo === 'agenda').length },
    ];
});

const totaleUsciteFiltrate = computed(() =>
    vociFiltrate.value
        .filter((v) => v.uscita && v.importo_cents !== null)
        .reduce((acc, v) => acc + (v.importo_cents ?? 0), 0),
);

const totaleIncassiFiltrati = computed(() =>
    vociFiltrate.value
        .filter((v) => !v.uscita && v.importo_cents !== null)
        .reduce((acc, v) => acc + (v.importo_cents ?? 0), 0),
);

// Un filtro che accorcia l'elenco non fa risalire la pagina: sotto la card resta lo spazio che manca (decisione 1054).
const { spazio, cambiaTenendoIlPosto } = useSpazioTenuto(spazioRicordato);

function selezionaOrizzonte(prossimo: OrizzonteScadenza): void {
    void cambiaTenendoIlPosto(() => {
        orizzonte.value = prossimo;
        limiteVisibili.value = 15;
    });
}

function alternaOrizzonte(target: Exclude<OrizzonteScadenza, 'tutte'>): void {
    selezionaOrizzonte(orizzonte.value === target ? 'tutte' : target);
}

function selezionaCategoria(prossima: FiltroTipoScadenza): void {
    void cambiaTenendoIlPosto(() => {
        categoria.value = prossima;
        limiteVisibili.value = 15;
    });
}

// Lo stato vuoto sul modello di quello delle attività recenti (`AttivitaRecentiStudio.vue`, decisione 1054).
const statoVuoto = computed(() =>
    voci.value.length === 0
        ? {
              icona: CalendarClock,
              titolo: 'Nessuna scadenza in programma',
              descrizione: "Qui arrivano le scadenze delle fatture, degli F24, dei piani rate, delle assemblee e dell'agenda.",
          }
        : {
              icona: Search,
              titolo: 'Nessuna scadenza con questi filtri',
              descrizione: "Prova un altro periodo o un'altra categoria qui sopra, oppure torna a «Tutte».",
          },
);

function apriUrl(url: string): void {
    router.visit(url);
}

</script>

<template>
    <!-- Le scadenze non ancora arrivate: l'icona degli elenchi, nello spazio che avrà la scheda (decisione 1446). -->
    <AttesaDellaScheda v-if="!scadenze" data-caricamento-scadenze frase="Carico le scadenze…">
        <div class="space-y-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div v-for="i in 4" :key="i" class="h-32" />
            </div>
            <div class="h-72" />
        </div>
    </AttesaDellaScheda>

    <div v-else class="space-y-5" data-spazio-tenuto :style="spazio > 0 ? { paddingBottom: `${spazio}px` } : undefined">
        <!-- 4 KPI SCADENZE (cliccabili per filtrare l'orizzonte) -->
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <button
                type="button"
                data-kpi-scad="scadute"
                class="group flex cursor-pointer flex-col items-stretch justify-between overflow-hidden rounded-xl border bg-card text-left shadow-2xs transition-all"
                :class="
                    orizzonte === 'scadute'
                        ? 'border-foreground ring-1 ring-foreground'
                        : 'border-border hover:border-slate-300 hover:shadow-sm dark:hover:border-slate-700'
                "
                @click="alternaOrizzonte('scadute')"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Scadute da evadere</span>
                        <span
                            class="size-2 rounded-full"
                            :class="scadenze.riepilogo.scadute_count > 0 ? 'bg-rose-500' : 'bg-emerald-500'"
                        />
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-baseline gap-2">
                        <span class="text-2xl font-bold tracking-tight text-foreground tabular-nums">
                            {{ scadenze.riepilogo.scadute_count }}
                        </span>
                        <span
                            class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-xs font-semibold tabular-nums"
                            :class="
                                scadenze.riepilogo.scadute_count > 0
                                    ? 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300'
                                    : 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
                            "
                        >
                            {{
                                scadenze.riepilogo.scadute_count > 0
                                    ? formatEuroCents(scadenze.riepilogo.scadute_cents)
                                    : 'Tutto in regola'
                            }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">Fatture e deleghe oltre la scadenza</p>
                </div>
                <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-4 py-2 text-xs font-medium text-foreground">
                    <span>{{ orizzonte === 'scadute' ? 'Filtro attivo · mostra tutte' : 'Filtra le scadute' }}</span>
                    <ArrowRight class="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                </div>
            </button>

            <button
                type="button"
                data-kpi-scad="7gg"
                class="group flex cursor-pointer flex-col items-stretch justify-between overflow-hidden rounded-xl border bg-card text-left shadow-2xs transition-all"
                :class="
                    orizzonte === '7gg'
                        ? 'border-foreground ring-1 ring-foreground'
                        : 'border-border hover:border-slate-300 hover:shadow-sm dark:hover:border-slate-700'
                "
                @click="alternaOrizzonte('7gg')"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Prossimi 7 giorni</span>
                        <Clock class="size-4 shrink-0 text-muted-foreground" />
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-baseline gap-2">
                        <span class="text-2xl font-bold tracking-tight text-foreground tabular-nums">
                            {{ scadenze.riepilogo.prossimi_7gg_count }}
                        </span>
                        <span class="text-xs text-muted-foreground">impegni in arrivo</span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">Fornitori, rate e appuntamenti imminenti</p>
                </div>
                <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-4 py-2 text-xs font-medium text-foreground">
                    <span>{{ orizzonte === '7gg' ? 'Filtro attivo · mostra tutte' : 'Filtra i prossimi 7 gg' }}</span>
                    <ArrowRight class="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                </div>
            </button>

            <button
                type="button"
                data-kpi-scad="30gg"
                class="group flex cursor-pointer flex-col items-stretch justify-between overflow-hidden rounded-xl border bg-card text-left shadow-2xs transition-all"
                :class="
                    orizzonte === '30gg'
                        ? 'border-foreground ring-1 ring-foreground'
                        : 'border-border hover:border-slate-300 hover:shadow-sm dark:hover:border-slate-700'
                "
                @click="alternaOrizzonte('30gg')"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Prossimi 30 giorni</span>
                        <CalendarClock class="size-4 shrink-0 text-muted-foreground" />
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-baseline gap-2">
                        <span class="text-2xl font-bold tracking-tight text-foreground tabular-nums">
                            {{ scadenze.riepilogo.prossimi_30gg_count }}
                        </span>
                        <span class="text-xs text-muted-foreground">scadenze programmate</span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">Vista unificata di tutti i moduli</p>
                </div>
                <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-4 py-2 text-xs font-medium text-foreground">
                    <span>{{ orizzonte === '30gg' ? 'Filtro attivo · mostra tutte' : 'Filtra i prossimi 30 gg' }}</span>
                    <ArrowRight class="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                </div>
            </button>

            <div
                data-kpi-scad="uscite"
                class="flex flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Uscite previste (F24 + fatture)</span>
                        <ReceiptText class="size-4 shrink-0 text-muted-foreground" />
                    </div>
                    <div class="mt-2.5 text-2xl font-bold tracking-tight text-foreground tabular-nums">
                        {{ formatEuroCents(scadenze.riepilogo.uscite_previste_cents) }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                        {{ scadenze.riepilogo.uscite_previste_count }} pagamenti tra scaduti e prossimi 30 gg
                    </p>
                </div>
                <div class="border-t border-border/60 bg-muted/30 px-4 py-2 text-xs text-muted-foreground">
                    Deleghe F24 aperte e fatture fornitori
                </div>
            </div>
        </section>

        <!-- TIMELINE CRONOLOGICA UNIFICATA -->
        <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
            <div class="space-y-3 border-b border-border/60 px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-[15px] font-semibold text-foreground">Scadenze dello studio</h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Timeline cronologica generata da Fatture, F24, Piani rate, Assemblee e Agenda
                        </p>
                    </div>

                    <div class="inline-flex gap-0.5" v-sfuma-ai-bordi :class="BARRA_SCHEDE">
                        <button
                            v-for="item in [
                                { k: 'tutte' as const, l: 'Tutte', c: conteggiOrizzonte.tutte },
                                { k: 'scadute' as const, l: 'Scadute', c: conteggiOrizzonte.scadute },
                                { k: '7gg' as const, l: '7 giorni', c: conteggiOrizzonte['7gg'] },
                                { k: '30gg' as const, l: '30 giorni', c: conteggiOrizzonte['30gg'] },
                            ]"
                            :key="item.k"
                            type="button"
                            :data-orizzonte-scad="item.k"
                            class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md px-2.5 font-medium transition-colors"
                            :aria-pressed="orizzonte === item.k ? 'true' : 'false'"
                            :class="classiScheda(orizzonte === item.k)"
                            @click="selezionaOrizzonte(item.k)"
                        >
                            <span>{{ item.l }}</span>
                            <span
                                class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-md px-1 text-[11px] leading-none font-semibold tabular-nums"
                                :class="classiNumeroScheda(orizzonte === item.k)"
                            >
                                {{ item.c }}
                            </span>
                        </button>
                    </div>
                </div>

                <div class="flex gap-1" v-sfuma-ai-bordi :class="BARRA_SCHEDE">
                    <button
                        v-for="cat in categorieTab"
                        :key="cat.key"
                        type="button"
                        :data-categoria-scad="cat.key"
                        class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md px-2.5 font-medium transition-colors"
                        :aria-pressed="categoria === cat.key ? 'true' : 'false'"
                        :class="classiScheda(categoria === cat.key)"
                        @click="selezionaCategoria(cat.key)"
                    >
                        <span>{{ cat.label }}</span>
                        <span
                            class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-md px-1 text-[11px] leading-none font-semibold tabular-nums"
                            :class="classiNumeroScheda(categoria === cat.key)"
                        >
                            {{ cat.count }}
                        </span>
                    </button>
                </div>
            </div>

            <div v-if="gruppi.length > 0" class="divide-y divide-border/60">
                <template v-for="gruppo in gruppi" :key="gruppo.chiave">
                    <!-- Il titolo del gruppo, con il pallino del suo colore: spiega i pallini delle righe. -->
                    <div
                        v-if="gruppo.titolo"
                        :data-gruppo-scadenze="gruppo.chiave"
                        class="flex items-center gap-2 bg-muted/30 px-5 py-2 text-xs font-medium text-muted-foreground"
                    >
                        <span class="size-1.5 rounded-full" :class="gruppo.chiave === 'scadute' ? 'bg-rose-500' : 'bg-amber-500'" />
                        <span>{{ gruppo.titolo }}</span>
                        <span
                            class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-md px-1 text-[11px] leading-none font-semibold tabular-nums"
                            :class="classiNumeroScheda(false)"
                        >
                            {{ gruppo.totale }}
                        </span>
                    </div>
                    <div
                        v-for="voce in gruppo.voci"
                        :key="voce.id"
                        :data-voce-scadenza="voce.tipo"
                        class="flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 transition-colors hover:bg-muted/40 max-md:gap-y-2.5"
                    >
                        <!-- Sul telefono la riga sta su due piani: la data con il testo intero, sotto l'importo e il pulsante. -->
                        <div class="flex min-w-0 flex-1 items-center gap-4 max-md:basis-full max-md:items-start">
                            <div
                                class="flex w-12 shrink-0 flex-col items-center justify-center rounded-lg border py-1.5 tabular-nums"
                                :class="
                                    voce.orizzonte === 'scadute'
                                        ? 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300'
                                        : 'border-border bg-muted/40 text-foreground'
                                "
                            >
                                <span class="text-base leading-none font-bold">{{ formatGiornoMese(voce.data).giorno }}</span>
                                <span
                                    class="mt-0.5 text-[11px] font-semibold"
                                    :class="voce.orizzonte === 'scadute' ? '' : 'text-muted-foreground'"
                                >
                                    {{ formatGiornoMese(voce.data).mese }}
                                </span>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2 max-md:gap-y-1">
                                    <BadgeElenco class="border-border bg-muted/40 text-foreground">
                                        <!-- Il pallino dice il tempo, per ogni tipo: rosso se è scaduta, arancione se arriva (decisione 1054). -->
                                        <span
                                            data-pallino-scadenza
                                            class="size-1.5 rounded-full"
                                            :class="voce.orizzonte === 'scadute' ? 'bg-rose-500' : 'bg-amber-500'"
                                        />
                                        <span>{{ etichettaTipoScadenza(voce.tipo) }}</span>
                                    </BadgeElenco>
                                    <span class="truncate text-[13.5px] font-semibold text-foreground max-md:order-last max-md:basis-full max-md:leading-snug max-md:whitespace-normal">{{ voce.titolo }}</span>
                                    <span
                                        class="text-xs font-medium whitespace-nowrap tabular-nums"
                                        :class="
                                            voce.orizzonte === 'scadute'
                                                ? 'text-rose-600 dark:text-rose-400'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        {{ etichettaDeltaScadenza(voce.giorni_delta) }}
                                    </span>
                                </div>
                                <div class="mt-0.5 truncate text-xs text-muted-foreground max-md:whitespace-normal">
                                    {{ voce.condominio }} · {{ voce.dettaglio }}
                                </div>
                            </div>
                        </div>

                        <div class="ml-auto flex shrink-0 items-center gap-3 max-md:w-full max-md:pl-16">
                            <div v-if="voce.importo_cents !== null" class="text-right tabular-nums max-md:flex max-md:items-baseline max-md:gap-1.5">
                                <div class="text-[13px] font-semibold text-foreground">
                                    {{ formatEuroCents(voce.importo_cents) }}
                                </div>
                                <div class="text-[11px] text-muted-foreground">
                                    {{ voce.uscita ? 'Uscita' : 'Incasso rate' }}
                                </div>
                            </div>

                            <button
                                type="button"
                                class="ml-auto inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md border border-neutral-200/90 bg-neutral-100 px-2.5 text-[11.5px] font-semibold whitespace-nowrap text-neutral-800 transition-colors hover:border-neutral-900 hover:bg-neutral-900 hover:text-white dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:border-neutral-100 dark:hover:bg-neutral-100 dark:hover:text-neutral-950"
                                @click="apriUrl(voce.url)"
                            >
                                <span>{{ voce.azione_label }}</span>
                                <ArrowRight class="size-3.5" />
                            </button>
                        </div>
                    </div>
                    <div
                        v-if="gruppo.altre > 0"
                        data-altre-scadute
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-2.5 text-xs text-muted-foreground"
                    >
                        <span>{{ gruppo.altre === 1 ? "e un'altra scaduta" : `e altre ${gruppo.altre} scadute` }}</span>
                        <button
                            type="button"
                            data-azione="vedi-le-scadute"
                            class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-md border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            @click="selezionaOrizzonte('scadute')"
                        >
                            <span>Vedi le scadute</span>
                            <ArrowRight class="size-3.5" />
                        </button>
                    </div>
                </template>
            </div>

            <div v-else data-stato-vuoto-scadenze class="p-5">
                <div class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-10 text-center">
                    <div class="flex size-11 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs">
                        <component :is="statoVuoto.icona" class="size-5" aria-hidden="true" />
                    </div>
                    <p class="mt-3.5 text-sm font-semibold text-foreground">
                        {{ statoVuoto.titolo }}
                    </p>
                    <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                        {{ statoVuoto.descrizione }}
                    </p>
                </div>
            </div>

            <div
                v-if="rimanenti > 0"
                class="flex justify-center border-t border-border/60 py-2.5"
            >
                <button
                    type="button"
                    data-azione="mostra-altre-scadenze"
                    class="inline-flex h-[30px] cursor-pointer items-center rounded-md border border-neutral-300 bg-card px-3 text-xs font-medium text-foreground transition-colors hover:bg-muted dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="limiteVisibili += 15"
                >
                    Mostra altre scadenze ({{ rimanenti }} rimanenti)
                </button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground tabular-nums">
                <span>
                    <template v-if="totaleUsciteFiltrate > 0">
                        Uscite nel filtro: <strong class="font-semibold text-foreground">{{ formatEuroCents(totaleUsciteFiltrate) }}</strong>
                    </template>
                    <template v-else>Nessuna uscita economica nel filtro</template>
                    <template v-if="totaleIncassiFiltrati > 0">
                        · Rate in incasso: <strong class="font-semibold text-foreground">{{ formatEuroCents(totaleIncassiFiltrati) }}</strong>
                    </template>
                </span>
                <span>{{ vociFiltrate.length }} {{ vociFiltrate.length === 1 ? 'scadenza' : 'scadenze' }} nel filtro</span>
            </div>
        </section>
    </div>
</template>
