<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { InfiniteScroll, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    CheckCircle2,
    Clock,
    FileSpreadsheet,
    Landmark,
    Loader2,
    TrendingDown,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { BARRA_SCHEDE, classiScheda } from '@/lib/dashboard/barraSchede';
import {
    classiStatoSalute,
    etichettaStatoSalute,
    filtraSeriePerPeriodo,
    formatEuroCents,
    formatEuroCompatto,
    ordinaSaluteCondomini,
    type OrdinamentoSalute,
    type PeriodoStatistiche,
    type ProssimaF24Studio,
    type PuntoMensileStudio,
    type StatisticheStudio,
} from '@/lib/dashboard/statisticheStudio';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

const props = defineProps<{
    statistiche: StatisticheStudio;
    condominioScelto: number | null;
    f24Aperti?: {
        data: ProssimaF24Studio[];
    };
}>();

const elencoF24 = computed<ProssimaF24Studio[]>(
    () => props.f24Aperti?.data ?? props.statistiche.operativita.prossime_f24,
);

const periodo = ref<PeriodoStatistiche>('12m');
const ordinamento = ref<OrdinamentoSalute>('insoluti');
const indiceHover = ref<number | null>(null);

const serieVisibile = computed<PuntoMensileStudio[]>(() =>
    filtraSeriePerPeriodo(props.statistiche.serie_mensile, periodo.value),
);

const haMovimentiNelGrafico = computed(() =>
    serieVisibile.value.some((p) => p.incassi_cents > 0 || p.uscite_cents > 0),
);

const totaleIncassiSerie = computed(() =>
    serieVisibile.value.reduce((acc, p) => acc + p.incassi_cents, 0),
);

const totaleUsciteSerie = computed(() =>
    serieVisibile.value.reduce((acc, p) => acc + p.uscite_cents, 0),
);

const saldoNettoSerie = computed(() => totaleIncassiSerie.value - totaleUsciteSerie.value);

const valoreMassimoGrafico = computed(() => {
    const massimo = Math.max(
        ...serieVisibile.value.map((p) => Math.max(p.incassi_cents, p.uscite_cents)),
        0,
    );

    return massimo > 0 ? Math.ceil(massimo * 1.15) : 100000;
});

const righeGrigliaY = computed(() => {
    const max = valoreMassimoGrafico.value;
    return [0, 1, 2, 3, 4].map((passo) => {
        const valore = Math.round((max / 4) * passo);
        const y = 234 - (216 * passo) / 4;
        return { valore, y, etichetta: formatEuroCompatto(valore) };
    });
});

const barreGrafico = computed(() => {
    const punti = serieVisibile.value;
    if (punti.length === 0) {
        return [];
    }
    const padL = 56;
    const plotW = 610;
    const plotH = 216;
    const baseY = 234;
    const slotW = plotW / punti.length;
    const barW = Math.min(18, Math.max(9, slotW * 0.28));
    const gap = 4;
    const max = valoreMassimoGrafico.value;

    return punti.map((punto, idx) => {
        const cx = padL + idx * slotW + slotW / 2;
        const hInc = Math.max(punto.incassi_cents > 0 ? 3 : 0, (punto.incassi_cents / max) * plotH);
        const hUsc = Math.max(punto.uscite_cents > 0 ? 3 : 0, (punto.uscite_cents / max) * plotH);

        return {
            ...punto,
            idx,
            cx,
            bandX: cx - slotW * 0.44,
            bandW: slotW * 0.88,
            barW,
            incX: cx - barW - gap / 2,
            incY: baseY - hInc,
            incH: hInc,
            uscX: cx + gap / 2,
            uscY: baseY - hUsc,
            uscH: hUsc,
        };
    });
});

const puntoHover = computed(() =>
    indiceHover.value !== null ? (serieVisibile.value[indiceHover.value] ?? null) : null,
);

const classificaOrdinata = computed(() => {
    const filtrati = props.condominioScelto !== null
        ? props.statistiche.condomini_salute.filter((c) => c.id === props.condominioScelto)
        : props.statistiche.condomini_salute;

    return ordinaSaluteCondomini(filtrati, ordinamento.value);
});

const percentualeGuastiChiusi = computed(() => {
    const tot = props.statistiche.operativita.segnalazioni_totali_30gg;
    if (tot === 0) {
        return null;
    }

    return Math.round((props.statistiche.operativita.segnalazioni_chiuse_30gg / tot) * 100);
});

// I riquadri dell'operatività: le assemblee e i guasti solo a chi li vede (`assemblee_visibili`, `segnalazioni_visibili`); i versamenti F24 sempre.
const vedeAssemblee = computed(() => props.statistiche.operativita.assemblee_visibili !== false);
const vedeSegnalazioni = computed(() => props.statistiche.operativita.segnalazioni_visibili !== false);
const colonneOperativita = computed(() => ['grid-cols-1', 'grid-cols-2', 'grid-cols-3'][Number(vedeAssemblee.value) + Number(vedeSegnalazioni.value)]);

// La parte degli F24 da versare che non è ancora in una delega, e la pagina «Ritenute e F24» quando è di un condominio solo (`StudioStatisticheService`).
const fuoriDelegaCents = computed(() => props.statistiche.operativita.f24_fuori_delega_cents ?? 0);
const fuoriDelegaCondomini = computed(() => props.statistiche.operativita.f24_fuori_delega_condomini ?? 0);
const fuoriDelegaUrl = computed(() => props.statistiche.operativita.f24_fuori_delega_url ?? null);

const totaleImpegni30gg = computed(
    () =>
        props.statistiche.operativita.f24_aperti_cents +
        props.statistiche.operativita.fatture_scadenza_30gg_cents,
);

function formatDataBreve(dataIso: string | null): string {
    if (!dataIso) {
        return 'Senza data';
    }
    const parti = dataIso.slice(0, 10).split('-');
    if (parti.length !== 3) {
        return dataIso;
    }

    return `${parti[2]}/${parti[1]}/${parti[0]}`;
}

function apriGestionale(url: string): void {
    router.visit(url);
}
</script>

<template>
    <div data-scheda="statistiche" class="space-y-5">
        <!-- 4 KPI finanziari reali -->
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div
                data-kpi-stat="incassato"
                class="flex flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Rate incassate</span>
                        <CheckCircle2 class="size-4 shrink-0 text-muted-foreground" />
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-baseline gap-2">
                        <span class="text-2xl font-bold tracking-tight text-foreground tabular-nums">
                            {{ formatEuroCents(statistiche.riepilogo.incassato_cents) }}
                        </span>
                        <span
                            class="inline-flex items-center rounded-md border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-xs font-semibold text-emerald-700 tabular-nums dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
                        >
                            {{ statistiche.riepilogo.tasso_riscossione.toLocaleString('it-IT', { maximumFractionDigits: 1 }) }}%
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                        Su {{ formatEuroCents(statistiche.riepilogo.emesso_cents) }} di quote emesse
                    </p>
                </div>
                <div class="border-t border-border/60 bg-muted/30 px-4 py-2 text-xs text-muted-foreground">
                    Riscossione effettiva sulle rate emesse
                </div>
            </div>

            <div
                data-kpi-stat="insoluti"
                class="flex flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Insoluti da recuperare</span>
                        <Clock class="size-4 shrink-0 text-muted-foreground" />
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-baseline gap-2">
                        <span class="text-2xl font-bold tracking-tight text-foreground tabular-nums">
                            {{ formatEuroCents(statistiche.riepilogo.insoluto_cents) }}
                        </span>
                    </div>
                    <!-- Una riga sola sotto la cifra, come «Liquidità conti e casse» (decisione 1450): le posizioni e, in colore, le persone oltre i sei mesi.
                         Se la card è stretta va a capo solo dopo il «·», mai dentro una delle due parti. -->
                    <p data-insoluti-riga class="mt-1 text-xs text-muted-foreground tabular-nums">
                        <!-- Lo spazio fra le due parti è scritto (`{{ ' ' }}`): fra due elementi su righe diverse Vue lo toglie, e la riga non andrebbe più a capo. -->
                        <span class="whitespace-nowrap"
                            >{{ statistiche.riepilogo.posizioni_scadute }}
                            {{ statistiche.riepilogo.posizioni_scadute === 1 ? 'scaduta' : 'scadute' }} ·</span
                        >{{ ' ' }}<span
                            v-if="statistiche.riepilogo.scadute_oltre_6_mesi > 0"
                            data-oltre-sei-mesi
                            class="font-medium whitespace-nowrap text-rose-700 dark:text-rose-300"
                        >
                            {{ statistiche.riepilogo.scadute_oltre_6_mesi }}
                            {{ statistiche.riepilogo.scadute_oltre_6_mesi === 1 ? 'persona' : 'persone' }} oltre i sei mesi
                        </span>
                        <span v-else data-oltre-sei-mesi class="font-medium whitespace-nowrap text-emerald-700 dark:text-emerald-300">nessuno oltre i sei mesi</span>
                    </p>
                </div>
                <div class="border-t border-border/60 bg-muted/30 px-4 py-2 text-xs text-muted-foreground">
                    Rate emesse con scadenza superata
                </div>
            </div>

            <div
                data-kpi-stat="liquidita"
                class="flex flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Liquidità conti e casse</span>
                        <Landmark class="size-4 shrink-0 text-muted-foreground" />
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-baseline gap-2">
                        <span class="text-2xl font-bold tracking-tight text-foreground tabular-nums">
                            {{ formatEuroCents(statistiche.riepilogo.liquidita_cents) }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                        Impegni prossimi 30 gg: {{ formatEuroCents(totaleImpegni30gg) }}
                    </p>
                </div>
                <div class="border-t border-border/60 bg-muted/30 px-4 py-2 text-xs text-muted-foreground">
                    Saldo reale di banche, casse e fondi attivi
                </div>
            </div>

            <div
                data-kpi-stat="uscite"
                class="flex flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
            >
                <div class="p-4">
                    <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                        <span>Uscite registrate (12 mesi)</span>
                        <TrendingDown class="size-4 shrink-0 text-slate-500 dark:text-slate-400" />
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-baseline gap-2">
                        <span class="text-2xl font-bold tracking-tight text-foreground tabular-nums">
                            {{ formatEuroCents(statistiche.riepilogo.uscite_periodo_cents) }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                        Fornitori, deleghe F24 e regolazioni a giornale
                    </p>
                </div>
                <div class="border-t border-border/60 bg-muted/30 px-4 py-2 text-xs text-muted-foreground">
                    Al netto degli storni contabili
                </div>
            </div>
        </section>

        <!-- Grafico flussi + Operatività e scadenze fiscali -->
        <section class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
            <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-3.5">
                    <div>
                        <h3 class="text-[15px] font-semibold text-foreground">Incassi e uscite nel tempo</h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Movimenti reali registrati sui conti e sulle casse attive
                        </p>
                    </div>
                    <div class="inline-flex gap-0.5" v-sfuma-ai-bordi :class="BARRA_SCHEDE">
                        <button
                            type="button"
                            data-periodo="6m"
                            class="h-7 cursor-pointer rounded-md px-2.5 text-xs font-medium transition-colors"
                            :aria-pressed="periodo === '6m' ? 'true' : 'false'"
                            :class="classiScheda(periodo === '6m')"
                            @click="periodo = '6m'"
                        >
                            6 mesi
                        </button>
                        <button
                            type="button"
                            data-periodo="12m"
                            class="h-7 cursor-pointer rounded-md px-2.5 text-xs font-medium transition-colors"
                            :aria-pressed="periodo === '12m' ? 'true' : 'false'"
                            :class="classiScheda(periodo === '12m')"
                            @click="periodo = '12m'"
                        >
                            12 mesi
                        </button>
                    </div>
                </div>

                <div class="flex-1 px-5 py-4">
                    <div class="mb-3 flex min-h-7 flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-4 text-xs text-muted-foreground">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="size-2.5 rounded-xs bg-neutral-900 dark:bg-neutral-100" />
                                Incassi
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="size-2.5 rounded-xs bg-neutral-300 dark:bg-neutral-600" />
                                Uscite
                            </span>
                        </div>
                        <div
                            class="inline-flex h-7 items-center rounded-md border px-2.5 text-xs tabular-nums transition-opacity"
                            :class="
                                puntoHover
                                    ? 'border-border bg-muted/50 text-foreground opacity-100'
                                    : 'border-transparent bg-transparent text-muted-foreground opacity-70'
                            "
                        >
                            <template v-if="puntoHover">
                                <span class="font-semibold">{{ puntoHover.etichetta }}</span>
                                <span class="mx-1">·</span>
                                <span>Incassi&nbsp;</span>
                                <span class="font-semibold text-foreground">
                                    {{ formatEuroCents(puntoHover.incassi_cents) }}
                                </span>
                                <span class="mx-1">·</span>
                                <span>Uscite&nbsp;</span>
                                <span class="font-semibold text-muted-foreground">{{ formatEuroCents(puntoHover.uscite_cents) }}</span>
                            </template>
                            <span v-else>Passa su un mese per i dettagli</span>
                        </div>
                    </div>

                    <div v-if="haMovimentiNelGrafico" class="w-full overflow-x-auto">
                        <svg
                            viewBox="0 0 680 262"
                            class="h-auto w-full min-w-[460px] select-none"
                            role="img"
                            aria-label="Grafico mensile incassi e uscite"
                            @mouseleave="indiceHover = null"
                        >
                            <g v-for="riga in righeGrigliaY" :key="riga.y">
                                <line
                                    x1="56"
                                    x2="668"
                                    :y1="riga.y"
                                    :y2="riga.y"
                                    class="stroke-border"
                                    :stroke-dasharray="riga.valore === 0 ? undefined : '3 3'"
                                />
                                <text
                                    x="48"
                                    :y="riga.y + 4"
                                    text-anchor="end"
                                    class="fill-muted-foreground text-[11px] tabular-nums"
                                >
                                    {{ riga.etichetta }}
                                </text>
                            </g>

                            <g
                                v-for="barra in barreGrafico"
                                :key="barra.chiave"
                                class="cursor-pointer"
                                @mouseenter="indiceHover = barra.idx"
                            >
                                <rect
                                    :x="barra.bandX"
                                    y="14"
                                    :width="barra.bandW"
                                    height="220"
                                    rx="6"
                                    :class="indiceHover === barra.idx ? 'fill-muted/50' : 'fill-transparent'"
                                />
                                <rect
                                    :x="barra.incX"
                                    :y="barra.incY"
                                    :width="barra.barW"
                                    :height="barra.incH"
                                    rx="3"
                                    class="fill-neutral-900 transition-opacity dark:fill-neutral-100"
                                />
                                <rect
                                    :x="barra.uscX"
                                    :y="barra.uscY"
                                    :width="barra.barW"
                                    :height="barra.uscH"
                                    rx="3"
                                    class="fill-neutral-300 transition-opacity dark:fill-neutral-600"
                                />
                                <text
                                    :x="barra.cx"
                                    y="254"
                                    text-anchor="middle"
                                    class="fill-muted-foreground text-[11px]"
                                >
                                    {{ barra.etichetta }}
                                </text>
                            </g>
                        </svg>
                    </div>

                    <!-- Lo stato vuoto sul modello di quello delle attività recenti (`AttivitaRecentiStudio.vue`, decisione 1054). -->
                    <div
                        v-else
                        data-stato-vuoto-movimenti
                        class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-10 text-center"
                    >
                        <div class="flex size-11 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs">
                            <FileSpreadsheet class="size-5" aria-hidden="true" />
                        </div>
                        <p class="mt-3.5 text-sm font-semibold text-foreground">Nessun movimento registrato nel periodo</p>
                        <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                            Appena registri incassi di rate, pagamenti ai fornitori o F24, il grafico mensile si aggiorna in automatico.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground tabular-nums">
                    <span>
                        Incassi: <strong class="text-foreground">{{ formatEuroCents(totaleIncassiSerie) }}</strong> ·
                        Uscite: <strong class="text-foreground">{{ formatEuroCents(totaleUsciteSerie) }}</strong>
                    </span>
                    <span>
                        Saldo netto periodo:
                        <strong class="text-foreground">
                            {{ formatEuroCents(saldoNettoSerie) }}
                        </strong>
                    </span>
                </div>
            </div>

            <!-- Operatività e scadenze fiscali -->
            <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                <div class="border-b border-border/60 px-5 py-3.5">
                    <h3 class="text-[15px] font-semibold text-foreground">Operatività e scadenze fiscali</h3>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        F24 da versare, fatture in scadenza e stato attività
                    </p>
                </div>

                <div class="flex-1 space-y-3 px-5 py-4">
                    <div class="grid gap-2.5 tabular-nums" :class="colonneOperativita">
                        <div v-if="vedeAssemblee" data-riquadro-operativita="assemblee" class="rounded-lg border border-border bg-muted/30 px-2.5 py-2">
                            <div class="text-[11px] text-muted-foreground">Assemblee anno</div>
                            <div class="mt-0.5 text-base font-bold text-foreground">
                                {{ statistiche.operativita.assemblee_anno_tenute }} / {{ statistiche.operativita.assemblee_anno_totali }}
                            </div>
                        </div>
                        <div v-if="vedeSegnalazioni" data-riquadro-operativita="guasti" class="rounded-lg border border-border bg-muted/30 px-2.5 py-2">
                            <div class="text-[11px] text-muted-foreground">Guasti chiusi (30g)</div>
                            <div class="mt-0.5 text-base font-bold text-foreground">
                                {{ percentualeGuastiChiusi !== null ? `${percentualeGuastiChiusi}%` : '—' }}
                            </div>
                        </div>
                        <div class="rounded-lg border border-border bg-muted/30 px-2.5 py-2">
                            <div class="text-[11px] text-muted-foreground">Versamenti F24</div>
                            <div class="mt-0.5 text-base font-bold text-foreground">
                                {{ statistiche.operativita.f24_aperti_count }}
                            </div>
                        </div>
                    </div>

                    <div class="divide-y divide-border/60">
                        <div class="flex items-center justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <div class="text-[13px] font-semibold text-foreground">F24 da versare</div>
                                <div class="text-xs text-muted-foreground tabular-nums">
                                    {{ statistiche.operativita.f24_aperti_count }}
                                    {{ statistiche.operativita.f24_aperti_count === 1 ? 'versamento F24' : 'versamenti F24' }}
                                </div>
                                <!-- Le ritenute pagate che non sono ancora in una delega (decisione 1454 (1)): la cifra le comprende, questa riga le dice a
                                     parte; «Aggiorna scadenze» della pagina «Ritenute e F24» le mette in una delega. -->
                                <div v-if="fuoriDelegaCents > 0" data-f24-fuori-delega class="mt-0.5 text-xs text-muted-foreground tabular-nums">
                                    di cui {{ formatEuroCents(fuoriDelegaCents) }} non ancora in una delega<template v-if="!fuoriDelegaUrl && fuoriDelegaCondomini > 1">,
                                        in {{ fuoriDelegaCondomini }} condomini</template>
                                    <template v-if="fuoriDelegaUrl">
                                        ·
                                        <button
                                            type="button"
                                            data-f24-aggiorna-scadenze
                                            title="Apre «Ritenute e F24» del condominio, con «Aggiorna scadenze»"
                                            class="cursor-pointer font-medium text-foreground underline underline-offset-2 hover:no-underline"
                                            @click="apriGestionale(fuoriDelegaUrl)"
                                        >
                                            Aggiorna scadenze
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <BadgeElenco
                                class="tabular-nums"
                                :class="
                                    statistiche.operativita.f24_aperti_cents > 0
                                        ? 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300'
                                        : 'border-border bg-muted text-muted-foreground'
                                "
                            >
                                {{ formatEuroCents(statistiche.operativita.f24_aperti_cents) }}
                            </BadgeElenco>
                        </div>

                        <div class="flex items-center justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <!-- Anche le scadute da tempo: per questo «scadute o entro 30 gg», non solo «entro 30 gg». «30 gg» non va a capo. -->
                                <div class="text-[13px] font-semibold text-foreground">Fatture fornitori scadute o entro 30&nbsp;gg</div>
                                <div class="text-xs text-muted-foreground tabular-nums">
                                    {{ statistiche.operativita.fatture_scadenza_30gg_count }}
                                    {{ statistiche.operativita.fatture_scadenza_30gg_count === 1 ? 'fattura da saldare' : 'fatture da saldare' }}
                                </div>
                            </div>
                            <BadgeElenco
                                class="tabular-nums"
                                :class="
                                    statistiche.operativita.fatture_scadenza_30gg_cents > 0
                                        ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300'
                                        : 'border-border bg-muted text-muted-foreground'
                                "
                            >
                                {{ formatEuroCents(statistiche.operativita.fatture_scadenza_30gg_cents) }}
                            </BadgeElenco>
                        </div>
                    </div>

                    <div
                        v-if="elencoF24.length > 0"
                        class="custom-scrollbar max-h-[156px] overflow-y-auto border-t border-border/60"
                    >
                        <InfiniteScroll v-if="f24Aperti" data="f24_aperti" preserve-url>
                            <div class="divide-y divide-border/60">
                                <button
                                    v-for="f24 in elencoF24"
                                    :key="f24.id"
                                    type="button"
                                    class="flex w-full cursor-pointer items-center justify-between gap-3 py-2 text-left transition-colors hover:bg-muted/30"
                                    @click="apriGestionale(f24.gestionale_url)"
                                >
                                    <div class="min-w-0">
                                        <div class="truncate text-[13px] font-semibold text-foreground max-md:whitespace-normal">{{ f24.condominio }}</div>
                                        <div class="text-xs text-muted-foreground tabular-nums">
                                            F24 · scadenza {{ formatDataBreve(f24.data_scadenza) }}
                                        </div>
                                    </div>
                                    <span class="shrink-0 text-xs font-semibold text-foreground tabular-nums">
                                        {{ formatEuroCents(f24.saldo_cents) }}
                                    </span>
                                </button>
                            </div>
                            <template #loading>
                                <div class="flex items-center justify-center py-3 text-muted-foreground">
                                    <Loader2 class="size-4 animate-spin" />
                                </div>
                            </template>
                        </InfiniteScroll>
                        <div v-else class="divide-y divide-border/60">
                            <button
                                v-for="f24 in elencoF24"
                                :key="f24.id"
                                type="button"
                                class="flex w-full cursor-pointer items-center justify-between gap-3 py-2 text-left transition-colors hover:bg-muted/30"
                                @click="apriGestionale(f24.gestionale_url)"
                            >
                                <div class="min-w-0">
                                    <div class="truncate text-[13px] font-semibold text-foreground max-md:whitespace-normal">{{ f24.condominio }}</div>
                                    <div class="text-xs text-muted-foreground tabular-nums">
                                        F24 · scadenza {{ formatDataBreve(f24.data_scadenza) }}
                                    </div>
                                </div>
                                <span class="shrink-0 text-xs font-semibold text-foreground tabular-nums">
                                    {{ formatEuroCents(f24.saldo_cents) }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground">
                    Dati letti in tempo reale dal giornale contabile dello studio.
                </div>
            </div>
        </section>

        <!-- Classifica salute economica per condominio (clic = apre gestionale) -->
        <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-3.5">
                <div>
                    <h3 class="text-[15px] font-semibold text-foreground">Salute economica per condominio</h3>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Clicca su Insoluto (→ Rate scadute), su Liquidità (→ Conti) o su Gestionale per intervenire subito
                    </p>
                </div>
                <div
                    v-if="classificaOrdinata.length > 1"
                    class="inline-flex gap-0.5"
                    v-sfuma-ai-bordi :class="BARRA_SCHEDE"
                >
                    <button
                        type="button"
                        data-ordina="insoluti"
                        class="h-7 cursor-pointer rounded-md px-2.5 text-xs font-medium transition-colors"
                        :aria-pressed="ordinamento === 'insoluti' ? 'true' : 'false'"
                        :class="classiScheda(ordinamento === 'insoluti')"
                        @click="ordinamento = 'insoluti'"
                    >
                        Per insoluti
                    </button>
                    <button
                        type="button"
                        data-ordina="riscossione"
                        class="h-7 cursor-pointer rounded-md px-2.5 text-xs font-medium transition-colors"
                        :aria-pressed="ordinamento === 'riscossione' ? 'true' : 'false'"
                        :class="classiScheda(ordinamento === 'riscossione')"
                        @click="ordinamento = 'riscossione'"
                    >
                        Per riscossione
                    </button>
                    <button
                        type="button"
                        data-ordina="liquidita"
                        class="h-7 cursor-pointer rounded-md px-2.5 text-xs font-medium transition-colors"
                        :aria-pressed="ordinamento === 'liquidita' ? 'true' : 'false'"
                        :class="classiScheda(ordinamento === 'liquidita')"
                        @click="ordinamento = 'liquidita'"
                    >
                        Per liquidità
                    </button>
                </div>
            </div>

            <!-- Sul telefono ogni condominio è una scheda: nome e pulsante, riscossione e stato, sotto le tre cifre con il loro nome. -->
            <div v-if="classificaOrdinata.length > 0" class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-[13px] tabular-nums max-md:block">
                    <thead class="max-md:hidden">
                        <tr class="border-b border-border bg-muted/30 text-xs font-medium text-muted-foreground">
                            <th class="px-5 py-2.5">Condominio</th>
                            <th class="px-4 py-2.5">Riscossione</th>
                            <th class="px-4 py-2.5 text-right">Emesso</th>
                            <th class="px-4 py-2.5 text-right">Insoluto</th>
                            <th class="px-4 py-2.5 text-right">Liquidità</th>
                            <th class="px-4 py-2.5 text-right">Stato</th>
                            <th class="px-5 py-2.5 text-right" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60 max-md:block">
                        <tr
                            v-for="condominio in classificaOrdinata"
                            :key="condominio.id"
                            :data-riga-condominio="condominio.id"
                            class="group cursor-pointer transition-colors hover:bg-muted/40 max-md:grid max-md:grid-cols-3 max-md:items-center max-md:gap-x-3 max-md:gap-y-2.5 max-md:px-5 max-md:py-4"
                            :class="condominioScelto === condominio.id ? 'bg-neutral-100/80 dark:bg-neutral-800/60' : ''"
                            @click="apriGestionale(condominio.gestionale_url)"
                        >
                            <td class="px-5 py-3 max-md:col-span-2 max-md:p-0">
                                <div class="font-semibold text-foreground">{{ condominio.nome }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ condominio.unita }} {{ condominio.unita === 1 ? 'unità' : 'unità' }}
                                </div>
                            </td>
                            <td class="min-w-[150px] px-4 py-3 max-md:order-2 max-md:col-span-2 max-md:p-0">
                                <div class="flex items-center gap-2.5">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                                        <div
                                            class="h-full rounded-full transition-all"
                                            :class="classiStatoSalute(condominio.stato).barra"
                                            :style="{ width: `${Math.min(100, Math.max(0, condominio.tasso_riscossione))}%` }"
                                        />
                                    </div>
                                    <span class="w-10 text-right text-xs font-semibold text-foreground">
                                        {{ condominio.emesso_cents > 0 ? `${Math.round(condominio.tasso_riscossione)}%` : '—' }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap text-muted-foreground max-md:order-4 max-md:self-start max-md:p-0 max-md:text-left">
                                <span class="mb-0.5 block text-xs font-normal text-muted-foreground md:hidden">Emesso</span>
                                <span class="inline-block max-md:py-0.5">{{ formatEuroCents(condominio.emesso_cents) }}</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap max-md:order-4 max-md:self-start max-md:p-0 max-md:text-left">
                                <span class="mb-0.5 block text-xs font-normal text-muted-foreground md:hidden">Insoluto</span>
                                <button
                                    type="button"
                                    :data-link-insoluti="condominio.id"
                                    class="cursor-pointer rounded-md px-1.5 py-0.5 font-semibold underline max-md:-ml-1.5 decoration-muted-foreground/50 underline-offset-4 transition-colors hover:bg-muted/60"
                                    :class="condominio.insoluto_cents > 0 ? 'text-foreground' : 'text-muted-foreground'"
                                    :title="`Apri Rate scadute di ${condominio.nome}`"
                                    @click.stop="apriGestionale(condominio.rate_scadute_url ?? condominio.gestionale_url)"
                                >
                                    {{ formatEuroCents(condominio.insoluto_cents) }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap max-md:order-4 max-md:self-start max-md:p-0 max-md:text-left">
                                <span class="mb-0.5 block text-xs font-normal text-muted-foreground md:hidden">Liquidità</span>
                                <button
                                    type="button"
                                    :data-link-liquidita="condominio.id"
                                    class="cursor-pointer rounded-md px-1.5 py-0.5 font-semibold underline max-md:-ml-1.5 decoration-muted-foreground/50 underline-offset-4 transition-colors hover:bg-muted/60"
                                    :class="
                                        condominio.liquidita_cents < 0
                                            ? 'text-rose-600 dark:text-rose-400'
                                            : 'text-foreground'
                                    "
                                    :title="`Apri conti e casse di ${condominio.nome}`"
                                    @click.stop="apriGestionale(condominio.casse_url ?? condominio.gestionale_url)"
                                >
                                    {{ formatEuroCents(condominio.liquidita_cents) }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-right max-md:order-3 max-md:p-0">
                                <BadgeElenco
                                    :class="classiStatoSalute(condominio.stato).badge"
                                >
                                    {{ etichettaStatoSalute(condominio.stato) }}
                                </BadgeElenco>
                            </td>
                            <td class="px-5 py-3 text-right max-md:order-1 max-md:self-start max-md:p-0">
                                <button
                                    type="button"
                                    :data-pulsante-gestionale="condominio.id"
                                    class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md border border-neutral-200/90 bg-neutral-100 px-2.5 text-[11.5px] font-semibold whitespace-nowrap text-neutral-800 transition-colors hover:border-neutral-900 hover:bg-neutral-900 hover:text-white dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:border-neutral-100 dark:hover:bg-neutral-100 dark:hover:text-neutral-950"
                                    @click.stop="apriGestionale(condominio.gestionale_url)"
                                >
                                    <span>Gestionale</span>
                                    <ArrowRight class="size-3.5" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-else data-stato-vuoto-condomini class="p-5">
                <div class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-10 text-center">
                    <div class="flex size-11 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs">
                        <Building2 class="size-5" aria-hidden="true" />
                    </div>
                    <p class="mt-3.5 text-sm font-semibold text-foreground">Nessun condominio registrato</p>
                    <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                        Qui arriva l'andamento di ogni condominio: la riscossione, gli insoluti e la liquidità.
                    </p>
                </div>
            </div>
        </section>
    </div>
</template>
