<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto «Statistiche» dell'Action inbox (decisioni 975 e 976): si apre a destra, largo 760 px e al telefono tutto lo schermo, e guarda indietro: quanti
 * compiti arrivano, quanti si chiudono e in quanto tempo, negli ultimi 3 mesi (per settimana) o negli ultimi 12 (per mese), del condominio scelto nella
 * pagina. In testa le linguette del periodo e quattro tessere; sotto cinque riquadri: «Arrivati e chiusi» (barre affiancate), «L'arretrato» (una linea),
 * «In tempo o in ritardo» (barre impilate), «Giorni per chiudere, per tipo» e «Per condominio». Sotto i due grafici a barre, «I numeri» apre la tabella.
 *
 * Il cassetto non chiede niente da sé: i numeri arrivano dalla pagina (`statistiche`, da `StatisticheDellInbox` nel server), e una linguetta chiede alla
 * pagina di rileggerli per l'altro periodo (`periodo`). Finché non ci sono, o sono ancora quelli dell'altro periodo, ci sono i segnaposto grigi.
 *
 * I grafici sono con Chart.js, come quelli della pagina (`GraficoDellInbox`): si registrano solo i pezzi che servono, e la pagina carica il cassetto a parte
 * (`defineAsyncComponent`), così Chart.js arriva solo con lui. Le tinte sono quelle provate con il validatore dei colori, i colori del tema si leggono quando
 * si disegna, e i grafici si ridisegnano quando il tema passa fra chiaro e scuro. I testi, i dati e le opzioni sono in
 * `resources/js/lib/inbox/statisticheDellInbox.ts`.
 */
import { computed } from 'vue';
import { Bar, Line } from 'vue-chartjs';
import { BarController, BarElement, CategoryScale, Chart, Filler, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js';
import { X } from 'lucide-vue-next';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { numero } from '@/lib/inbox/actionInbox';
import { coloreDelTema, scuro, useTemaDelGrafico } from '@/lib/gestionale/tesoreria/temaDelGrafico';
import {
    DESCRIZIONE, ETICHETTA_PERIODI, I_NUMERI, NESSUN_CHIUSO, NESSUN_CONDOMINIO, NOTA, PERIODI, RIQUADRI, TITOLO,
    colonneDeiNumeri, coloriDelleStatistiche, datiArretrato, datiArrivatiEChiusi, datiInTempo, descrizioneDelRiquadro, descrizioneDellArretrato,
    giorniTesto, larghezzaDelTipo, legenda, opzioniArretrato, opzioniBarre, pluginArretrato, quandoDellaColonna, suggerimentoDelTipo, tessere,
    testoDelPeriodo, unita,
    type Periodo, type Riquadro, type StatisticheDellInbox,
} from '@/lib/inbox/statisticheDellInbox';
import { CROCETTA } from '@/lib/finestre/pulsanti';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, CategoryScale, LinearScale, Filler, Tooltip);

const props = defineProps<{
    open: boolean;
    /** Assente o null: i numeri stanno arrivando. */
    statistiche?: StatisticheDellInbox | null;
    periodo: Periodo;
    /** Il nome del condominio scelto nella pagina; null per tutti. */
    condominio: string | null;
}>();
const emit = defineEmits<{
    (e: 'update:open', aperto: boolean): void;
    (e: 'periodo', periodo: Periodo): void;
}>();

/** I numeri del periodo scelto; mentre arrivano, o mentre sono ancora quelli dell'altro periodo, nessuno. */
const s = computed(() => (props.statistiche && props.statistiche.periodo === props.periodo ? props.statistiche : null));

function scegli(periodo: Periodo): void {
    if (periodo !== props.periodo) emit('periodo', periodo);
}

const ORDINE: Riquadro[] = ['arrivatiEChiusi', 'arretrato', 'inTempo', 'perTipo', 'perCondominio'];

// Il tema del momento: cambia quando la pagina passa fra chiaro e scuro, e con lui la chiave dei grafici, che si ridisegnano con i colori nuovi.
const tema = useTemaDelGrafico();
const colori = computed(() => {
    void tema.value;
    const buio = scuro();

    return coloriDelleStatistiche(buio, {
        testo: coloreDelTema('--muted-foreground', buio ? 'rgb(163, 163, 163)' : 'rgb(115, 115, 115)'),
        griglia: coloreDelTema('--border', buio ? 'rgb(38, 38, 38)' : 'rgb(237, 237, 237)'),
        cifre: coloreDelTema('--foreground', buio ? 'rgb(250, 250, 250)' : 'rgb(10, 10, 10)'),
        sfondo: coloreDelTema('--card', buio ? 'rgb(10, 10, 10)' : 'rgb(255, 255, 255)'),
    });
});

const colonne = computed(() => s.value?.colonne ?? []);
const grafici = computed(() => ({
    arrivatiEChiusi: { dati: datiArrivatiEChiusi(colonne.value, colori.value), opzioni: opzioniBarre(colonne.value, props.periodo, colori.value, false) },
    inTempo: { dati: datiInTempo(colonne.value, colori.value), opzioni: opzioniBarre(colonne.value, props.periodo, colori.value, true) },
    arretrato: { dati: datiArretrato(colonne.value, colori.value), opzioni: opzioniArretrato(colonne.value, props.periodo, colori.value) },
}));
// Il disegno sulla linea legge i colori quando disegna.
const pluginiArretrato = [pluginArretrato(() => colori.value)];

const ROSSO = 'text-red-600 dark:text-red-400';
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <!-- Il pulsante di serie del cassetto (la sola «X») lascia il posto a «Chiudi» scritto per intero. Largo 760 px; al telefono tutto lo schermo. -->
        <SheetContent class="w-full gap-0 overflow-y-auto p-0 [&>button:last-child]:hidden" style="max-width: 760px" data-testid="cassetto-statistiche">
            <SheetHeader class="sticky top-0 z-10 gap-0 border-b border-border bg-background px-5 py-4 text-left">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <SheetTitle class="text-base font-semibold text-foreground">{{ TITOLO }}</SheetTitle>
                        <SheetDescription class="mt-0.5 text-xs text-muted-foreground">{{ DESCRIZIONE }}</SheetDescription>
                    </div>
                    <SheetClose data-testid="chiudi-statistiche" :class="CROCETTA"><X class="size-4" aria-hidden="true" /><span class="sr-only">Chiudi</span></SheetClose>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <!-- Le linguette dell'elenco (LinguetteStatoElenco), senza il numero. -->
                    <nav :aria-label="ETICHETTA_PERIODI" class="inline-flex items-center gap-1 rounded-[10px] border border-border bg-card p-1 shadow-2xs">
                        <button
                            v-for="p in PERIODI"
                            :key="p.chiave"
                            type="button"
                            :data-periodo="p.chiave"
                            :aria-pressed="periodo === p.chiave ? 'true' : 'false'"
                            class="inline-flex h-7 shrink-0 cursor-pointer items-center rounded-[7px] px-2.5 text-[13px] whitespace-nowrap transition-colors"
                            :class="
                                periodo === p.chiave
                                    ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                    : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-slate-400 dark:hover:text-slate-100'
                            "
                            @click="scegli(p.chiave)"
                        >
                            {{ p.etichetta }}
                        </button>
                    </nav>
                    <span v-if="s" data-testid="date-statistiche" class="text-xs text-muted-foreground tabular-nums">{{ testoDelPeriodo(s, condominio) }}</span>
                    <Skeleton v-else class="h-4 w-56 max-w-full" />
                </div>
            </SheetHeader>

            <div class="space-y-3 p-5" :aria-busy="s ? 'false' : 'true'">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <template v-if="s">
                        <div v-for="t in tessere(s)" :key="t.chiave" :data-tessera="t.chiave" class="rounded-xl border border-border bg-card px-4 py-3 shadow-2xs">
                            <p class="text-xs font-medium text-muted-foreground">{{ t.titolo }}</p>
                            <p class="mt-1 text-2xl font-semibold text-foreground tabular-nums">{{ t.valore }}</p>
                            <p class="mt-0.5 text-xs text-muted-foreground">{{ t.sotto }}</p>
                        </div>
                    </template>
                    <template v-else>
                        <div v-for="i in 4" :key="i" data-testid="tessera-segnaposto" class="rounded-xl border border-border bg-card px-4 py-3 shadow-2xs">
                            <Skeleton class="h-3 w-16" />
                            <Skeleton class="mt-2 h-7 w-14" />
                            <Skeleton class="mt-2 h-3 w-24" />
                        </div>
                    </template>
                </div>

                <section v-for="r in ORDINE" :key="r" :data-riquadro="r" class="rounded-xl border border-border bg-card shadow-2xs">
                    <div class="border-b border-border/60 px-5 py-3.5">
                        <h3 class="text-sm font-semibold text-foreground">{{ RIQUADRI[r] }}</h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">{{ descrizioneDelRiquadro(r, periodo, s) }}</p>
                    </div>
                    <div class="px-5 py-4">
                        <Skeleton v-if="!s" data-testid="riquadro-segnaposto" class="h-32 w-full" />

                        <template v-else-if="r === 'arrivatiEChiusi' || r === 'inTempo'">
                            <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground" data-testid="legenda">
                                <span v-for="v in legenda(s, r)" :key="v.testo" class="inline-flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-full" :style="{ background: colori[v.chiave] }" aria-hidden="true" />
                                    {{ v.testo }}
                                    <strong class="font-semibold text-foreground tabular-nums">{{ numero(v.totale) }}</strong>
                                </span>
                            </div>
                            <div class="relative" :style="{ height: r === 'inTempo' ? '8rem' : '9rem' }">
                                <Bar :key="`${r}-${tema}`" :data="grafici[r].dati as any" :options="grafici[r].opzioni as any" aria-hidden="true" />
                            </div>
                            <details class="mt-3 text-xs text-muted-foreground" :data-numeri="r">
                                <summary class="cursor-pointer font-medium text-foreground">{{ I_NUMERI }}</summary>
                                <table class="mt-2 w-full table-fixed tabular-nums">
                                    <thead>
                                        <tr class="text-left">
                                            <th class="py-1 font-medium"><span class="sr-only">{{ unita(periodo) }}</span></th>
                                            <th v-for="k in colonneDeiNumeri(r)" :key="k.chiave" class="py-1 text-right font-medium">{{ k.testo }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="c in s.colonne" :key="c.da" class="border-t border-border/60">
                                            <td class="py-1">{{ quandoDellaColonna(c, periodo) }}</td>
                                            <td v-for="k in colonneDeiNumeri(r)" :key="k.chiave" class="py-1 text-right text-foreground">{{ numero(c[k.chiave]) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </details>
                        </template>

                        <div v-else-if="r === 'arretrato'" class="relative" style="height: 9rem" role="img" :aria-label="descrizioneDellArretrato(s.colonne, periodo)">
                            <Line :key="`${r}-${tema}`" :data="grafici.arretrato.dati as any" :options="grafici.arretrato.opzioni as any" :plugins="pluginiArretrato as any" aria-hidden="true" />
                        </div>

                        <template v-else-if="r === 'perTipo'">
                            <p v-if="!s.tipi.length" class="text-[13px] text-muted-foreground">{{ NESSUN_CHIUSO }}</p>
                            <ul v-else class="space-y-0.5" data-testid="per-tipo">
                                <li
                                    v-for="t in s.tipi"
                                    :key="t.tipo"
                                    :title="suggerimentoDelTipo(t)"
                                    class="grid items-center gap-3 rounded-md px-1.5 py-1 text-[13px] hover:bg-muted/50"
                                    style="grid-template-columns: minmax(0, 1fr) clamp(2rem, 14vw, 6rem) 5.5rem"
                                >
                                    <span class="min-w-0 truncate text-foreground">{{ t.nome }} <span class="text-xs text-muted-foreground">· {{ numero(t.chiusi) }}</span></span>
                                    <span class="h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                                        <span class="block h-full rounded-full" :style="{ width: `${larghezzaDelTipo(t, s.tipi)}%`, background: 'var(--foreground)', opacity: 0.72 }" />
                                    </span>
                                    <span class="text-right text-xs font-semibold text-foreground tabular-nums">{{ giorniTesto(t.mediana) }}</span>
                                </li>
                            </ul>
                        </template>

                        <template v-else>
                            <p v-if="!s.condomini.length" class="text-[13px] text-muted-foreground">{{ NESSUN_CONDOMINIO }}</p>
                            <!-- Le colonne fisse; al telefono «Chiusi» e «Per chiudere» escono. -->
                            <table v-else class="w-full table-fixed text-[13px]" data-testid="per-condominio">
                                <thead>
                                    <tr class="border-b border-border/60 text-xs text-muted-foreground">
                                        <th class="py-2 pr-2 text-left font-medium">Condominio</th>
                                        <th class="py-2 text-right font-medium" style="width: 4.5rem">Aperti</th>
                                        <th class="py-2 text-right font-medium" style="width: 4.5rem">Scaduti</th>
                                        <th class="hidden py-2 text-right font-medium sm:table-cell" style="width: 4.5rem">Chiusi</th>
                                        <th class="hidden py-2 text-right font-medium sm:table-cell" style="width: 6.5rem">Per chiudere</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="c in s.condomini" :key="c.id ?? 0" class="border-b border-border/60 last:border-b-0 hover:bg-muted/35">
                                        <td class="truncate py-2 pr-2 text-foreground">{{ c.nome }}</td>
                                        <td class="py-2 text-right text-foreground tabular-nums">{{ numero(c.aperti) }}</td>
                                        <td class="py-2 text-right font-medium tabular-nums" :class="c.scaduti ? ROSSO : 'text-muted-foreground'">{{ numero(c.scaduti) }}</td>
                                        <td class="hidden py-2 text-right text-foreground tabular-nums sm:table-cell">{{ numero(c.chiusi) }}</td>
                                        <td class="hidden py-2 text-right text-muted-foreground tabular-nums sm:table-cell">{{ giorniTesto(c.mediana) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </template>
                    </div>
                </section>

                <p class="px-1 text-xs text-muted-foreground">{{ NOTA }}</p>
            </div>
        </SheetContent>
    </Sheet>
</template>
