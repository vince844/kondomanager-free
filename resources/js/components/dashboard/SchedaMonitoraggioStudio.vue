<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, reactive, toRefs, type Component } from 'vue';
import { router, useRemember } from '@inertiajs/vue3';
import { ArrowRight, Building2, CircleCheck, Clock, Landmark, Percent, ReceiptText, Scale, Search, X } from 'lucide-vue-next';
import {
    AREE_CONTROLLO_STUDIO,
    calcolaAnelloSalute,
    checkupAreeSingoloCondominio,
    filtraCondominiMonitoraggio,
    type AreaControlloKey,
    type CondominioMonitoraggio,
    type DatiMonitoraggioStudio,
    type FiltroStatoMonitoraggio,
    type StatoMonitoraggio,
} from '@/lib/dashboard/scadenzeMonitoraggio';
import BadgeElenco from '@/components/BadgeElenco.vue';
import AttesaDellaScheda from '@/components/dashboard/AttesaDellaScheda.vue';
import { formatEuroCents, formatEuroCompatto } from '@/lib/dashboard/statisticheStudio';
import { useSpazioTenuto } from '@/composables/useSpazioTenuto';
import { BARRA_SCHEDE, classiNumeroScheda, classiScheda } from '@/lib/dashboard/barraSchede';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

const props = defineProps<{
    monitoraggio?: DatiMonitoraggioStudio;
    condominioScelto?: number | null;
}>();

// Lo stato, l'area e lo spazio tenuto sotto la card stanno nella cronologia del browser (`useRemember` di Inertia): tornando indietro da un
// condominio si ritrova il Monitoraggio com'era, allo stesso punto della pagina.
interface FiltriMonitoraggio {
    filtroStato: FiltroStatoMonitoraggio;
    areaAttiva: AreaControlloKey | null;
    spazio: number;
}
const filtri = useRemember(
    reactive<FiltriMonitoraggio>({ filtroStato: 'attenzionati', areaAttiva: null, spazio: 0 }),
    'dashboard:monitoraggio',
) as FiltriMonitoraggio;
const { filtroStato, areaAttiva, spazio: spazioRicordato } = toRefs(filtri);

const iconeArea: Record<AreaControlloKey, Component> = {
    liquidita: Landmark,
    morosita: Clock,
    f24: Percent,
    fornitori: ReceiptText,
    adempimenti: Scale,
};

const singoloCondominio = computed<CondominioMonitoraggio | null>(() => {
    if (!props.monitoraggio || !props.condominioScelto) {
        return null;
    }

    return props.monitoraggio.condomini.find((c) => c.id === props.condominioScelto) ?? null;
});

const anelloStudio = computed(() => {
    const r = props.monitoraggio?.riepilogo;
    if (!r) {
        return calcolaAnelloSalute(0, 0, 0);
    }

    return calcolaAnelloSalute(r.regolari, r.attenzione, r.critici);
});

const checkupSingolo = computed(() =>
    singoloCondominio.value ? checkupAreeSingoloCondominio(singoloCondominio.value) : null,
);

const anelloSingolo = computed(() => {
    const lista = checkupSingolo.value;
    if (!lista) {
        return null;
    }
    const ok = lista.filter((x) => x.statoArea === 'ok').length;
    const att = lista.filter((x) => x.statoArea === 'attenzione').length;
    const crit = lista.filter((x) => x.statoArea === 'critico').length;

    return {
        ok,
        totale: lista.length,
        geo: calcolaAnelloSalute(ok, att, crit),
    };
});

const areeArricchite = computed(() => {
    const mappa = new Map((props.monitoraggio?.aree ?? []).map((a) => [a.key, a]));
    const daVerificare = Math.max(
        1,
        (props.monitoraggio?.riepilogo.critici ?? 0) + (props.monitoraggio?.riepilogo.attenzione ?? 0),
    );

    return AREE_CONTROLLO_STUDIO.map((def) => {
        const stat = mappa.get(def.key) ?? { key: def.key, condomini_count: 0, critici_count: 0 };
        const anomaliaSingolo = singoloCondominio.value?.anomalie.find((a) => a.area === def.key) ?? null;
        const pct = singoloCondominio.value
            ? 100
            : stat.condomini_count > 0
              ? Math.max(12, Math.min(100, Math.round((stat.condomini_count / daVerificare) * 100)))
              : 0;

        return {
            ...def,
            // La regola con le soglie la scrive il server; quella della pagina resta solo se il server non la manda.
            criterio: ('criterio' in stat && stat.criterio) || def.criterio,
            condomini_count: stat.condomini_count,
            critici_count: stat.critici_count,
            anomaliaSingolo,
            pct,
        };
    });
});

const areaMetaAttiva = computed(() =>
    areaAttiva.value ? AREE_CONTROLLO_STUDIO.find((a) => a.key === areaAttiva.value) ?? null : null,
);

const condominiVisibili = computed(() => {
    if (!props.monitoraggio) {
        return [];
    }

    return filtraCondominiMonitoraggio(
        props.monitoraggio.condomini,
        filtroStato.value,
        areaAttiva.value,
        singoloCondominio.value !== null,
    );
});

const conteggioDaVerificare = computed(
    () => (props.monitoraggio?.riepilogo.critici ?? 0) + (props.monitoraggio?.riepilogo.attenzione ?? 0),
);

// Un filtro che accorcia l'elenco non fa risalire la pagina: sotto la card resta lo spazio che manca (decisione 1054).
const { spazio, cambiaTenendoIlPosto } = useSpazioTenuto(spazioRicordato);

function alternaArea(key: AreaControlloKey): void {
    void cambiaTenendoIlPosto(() => {
        areaAttiva.value = areaAttiva.value === key ? null : key;
        if (areaAttiva.value && filtroStato.value === 'regolare') {
            filtroStato.value = 'attenzionati';
        }
    });
}

function togliArea(): void {
    void cambiaTenendoIlPosto(() => {
        areaAttiva.value = null;
    });
}

function scegliFiltroStato(stato: FiltroStatoMonitoraggio): void {
    void cambiaTenendoIlPosto(() => {
        filtroStato.value = stato;
    });
}

function alternaFiltroDaLegenda(stato: 'regolare' | 'attenzione' | 'critico'): void {
    scegliFiltroStato(filtroStato.value === stato ? 'attenzionati' : stato);
}

// Lo stato vuoto sul modello di quello delle attività recenti (`AttivitaRecentiStudio.vue`, decisione 1054). Con «Da verificare» e
// nessuna area un elenco vuoto è una buona notizia, e lo dice.
const statoVuoto = computed<{ icona: Component; titolo: string; descrizione: string }>(() => {
    if ((props.monitoraggio?.condomini.length ?? 0) === 0) {
        return {
            icona: Building2,
            titolo: 'Nessun condominio da controllare',
            descrizione: 'Qui arrivano i condomini dello studio, con i controlli di ognuno.',
        };
    }
    // Con un condominio solo gli stati non filtrano: l'elenco si svuota solo scegliendo un'area.
    if (singoloCondominio.value) {
        return {
            icona: CircleCheck,
            titolo: "Niente da guardare in quest'area",
            descrizione: "Il condominio non ha anomalie in quest'area: togli l'area qui sopra per rivederlo.",
        };
    }
    if (filtroStato.value === 'attenzionati' && areaAttiva.value === null) {
        return {
            icona: CircleCheck,
            titolo: 'Nessun condominio da verificare',
            descrizione: "I controlli non hanno trovato niente da guardare: l'elenco completo è in «Tutti».",
        };
    }

    return {
        icona: Search,
        titolo: 'Nessun condominio con questi filtri',
        descrizione: "Prova un altro stato o un'altra area qui sopra, oppure torna a «Tutti».",
    };
});

function apriUrl(url: string): void {
    router.visit(url);
}

function classiStato(stato: StatoMonitoraggio): { badge: string; dot: string; label: string } {
    if (stato === 'critico') {
        return {
            badge: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300',
            dot: 'bg-rose-500',
            label: 'Critico',
        };
    }
    if (stato === 'attenzione') {
        return {
            badge: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
            dot: 'bg-amber-500',
            label: 'Attenzione',
        };
    }

    return {
        badge: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
        dot: 'bg-emerald-500',
        label: 'Regolare',
    };
}


// I criteri del riquadro accanto alla legenda, un livello per riga (Vincenzo, 19/12: prima stavano in una frase allineata a destra che andava a capo a metà).
const CRITERI_DI_CLASSIFICAZIONE = [
    {
        stato: 'critico',
        titolo: 'Critico',
        pallino: 'bg-rose-500',
        criteri: ['Cassa < € 0', 'risc. < 50%', 'F24 scaduti', 'fatture > 30 gg', 'rendiconto > 180 gg'],
    },
    {
        stato: 'attenzione',
        titolo: 'Attenzione',
        pallino: 'bg-amber-500',
        criteri: ['Cassa < € 1.500', 'risc. < 75%', 'F24 da versare', 'fatture ≤ 15 gg', 'nessuna assemblea'],
    },
] as const;
</script>

<template>
    <!-- I controlli non ancora arrivati: l'icona degli elenchi, nello spazio che avrà la scheda (decisione 1446). -->
    <AttesaDellaScheda v-if="!monitoraggio" data-caricamento-monitoraggio frase="Carico i controlli…">
        <div class="space-y-5">
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                <div class="h-80" />
                <div class="h-80" />
            </div>
            <div class="h-64" />
        </div>
    </AttesaDellaScheda>

    <div v-else class="space-y-5" data-spazio-tenuto :style="spazio > 0 ? { paddingBottom: `${spazio}px` } : undefined">
        <!-- RIGA SUPERIORE COMPATTA (1.65fr / 1fr, zero duplicati): Controlli per area + Anello salute -->
        <section class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
            <!-- Controlli preventivi per area -->
            <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-3.5">
                    <div>
                        <h3 class="text-[15px] font-semibold text-foreground">Controlli preventivi per area</h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Seleziona un ambito per isolare subito i condomini interessati
                        </p>
                    </div>
                    <button
                        v-if="areaAttiva"
                        type="button"
                        data-azione="azzera-area-monitoraggio"
                        class="inline-flex h-7 cursor-pointer items-center gap-1 rounded-md border border-border bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                        @click="togliArea()"
                    >
                        <span>Mostra tutte le aree</span>
                        <X class="size-3.5" />
                    </button>
                    <span v-else class="text-xs text-muted-foreground tabular-nums">
                        {{ monitoraggio.riepilogo.verifiche_aperte }} verifiche · {{ monitoraggio.riepilogo.totale_condomini }} fabbricati
                    </span>
                </div>

                <div class="flex-1 divide-y divide-border/60">
                    <button
                        v-for="area in areeArricchite"
                        :key="area.key"
                        type="button"
                        :data-area-controllo="area.key"
                        class="flex w-full cursor-pointer items-center justify-between gap-4 px-5 py-3 text-left transition-colors"
                        :class="
                            areaAttiva === area.key
                                ? 'bg-muted/70'
                                : 'hover:bg-muted/40'
                        "
                        @click="alternaArea(area.key)"
                    >
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <div
                                class="flex size-8 shrink-0 items-center justify-center rounded-lg border"
                                :class="
                                    areaAttiva === area.key
                                        ? 'border-foreground bg-foreground text-background'
                                        : 'border-border bg-muted/40 text-muted-foreground'
                                "
                            >
                                <component :is="iconeArea[area.key]" class="size-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <span class="truncate text-[13px] font-semibold text-foreground max-md:whitespace-normal">{{ area.titolo }}</span>
                                    <span
                                        v-if="areaAttiva === area.key"
                                        class="rounded-md border border-border bg-card px-1.5 py-0.5 text-xs font-medium text-foreground"
                                    >
                                        Filtro attivo
                                    </span>
                                </div>
                                <!-- La regola del server è lunga: con tutti i condomini va a capo, per leggerla intera. -->
                                <div
                                    data-criterio-area
                                    class="mt-0.5 text-xs text-muted-foreground"
                                    :class="singoloCondominio ? 'truncate max-md:whitespace-normal' : ''"
                                >
                                    <template v-if="singoloCondominio">
                                        {{ area.anomaliaSingolo ? area.anomaliaSingolo.testo : 'Nessuna anomalia rilevata' }}
                                    </template>
                                    <template v-else>{{ area.criterio }}</template>
                                </div>
                            </div>
                        </div>

                        <div class="hidden w-28 shrink-0 sm:block">
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full transition-all"
                                    :class="
                                        area.critici_count > 0
                                            ? 'bg-rose-500'
                                            : area.condomini_count > 0
                                              ? 'bg-amber-500'
                                              : 'bg-emerald-500'
                                    "
                                    :style="{ width: `${area.pct}%` }"
                                />
                            </div>
                        </div>

                        <div class="flex w-28 shrink-0 items-center justify-end gap-2 tabular-nums">
                            <template v-if="singoloCondominio">
                                <BadgeElenco
                                    v-if="area.anomaliaSingolo"
                                    :class="
                                        area.anomaliaSingolo.gravita === 'critico'
                                            ? classiStato('critico').badge
                                            : classiStato('attenzione').badge
                                    "
                                >
                                    {{ area.anomaliaSingolo.gravita === 'critico' ? 'Critico' : 'Attenzione' }}
                                </BadgeElenco>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-600 dark:text-emerald-400"
                                >
                                    <span class="size-1.5 rounded-full bg-emerald-500" />
                                    In ordine
                                </span>
                            </template>
                            <template v-else>
                                <span v-if="area.condomini_count === 0" class="text-xs font-medium text-muted-foreground">
                                    In ordine
                                </span>
                                <div v-else class="text-right">
                                    <div class="text-[13px] font-semibold text-foreground">
                                        {{ area.condomini_count }} {{ area.condomini_count === 1 ? 'condominio' : 'condomini' }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{
                                            area.critici_count > 0
                                                ? `${area.critici_count} ${area.critici_count === 1 ? 'critico' : 'critici'}`
                                                : 'Solo avvisi'
                                        }}
                                    </div>
                                </div>
                            </template>
                        </div>
                    </button>
                </div>

                <div class="border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground">
                    Ogni controllo interroga i dati contabili e documentali senza generare notifiche duplicate.
                </div>
            </div>

            <!-- Card destra: Check-up del singolo condominio filtrato OPPURE Stato di salute dello studio -->
            <div
                v-if="singoloCondominio && checkupSingolo && anelloSingolo"
                data-card-salute-singolo
                class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
            >
                <div class="flex items-center justify-between gap-2 border-b border-border/60 px-5 py-3.5">
                    <div class="min-w-0">
                        <h3 class="truncate text-[15px] font-semibold text-foreground max-md:whitespace-normal">Salute del condominio</h3>
                        <p class="mt-0.5 truncate text-xs text-muted-foreground max-md:whitespace-normal">
                            {{ singoloCondominio.nome }} · {{ singoloCondominio.unita }} unità
                        </p>
                    </div>
                    <BadgeElenco
                        :class="classiStato(singoloCondominio.stato).badge"
                    >
                        {{ classiStato(singoloCondominio.stato).label }}
                    </BadgeElenco>
                </div>

                <div class="flex flex-1 flex-col justify-between gap-4 px-5 py-4">
                    <div class="flex items-center justify-center gap-6 py-1">
                        <!-- Stesso anello continuo raggruppato per stato (Regolari / Attenzione / Critiche) -->
                        <div class="relative size-36 shrink-0">
                            <svg viewBox="0 0 160 160" class="size-full -rotate-90">
                                <circle cx="80" cy="80" r="64" fill="none" stroke-width="13" class="stroke-muted" />
                                <circle
                                    v-if="anelloSingolo.geo.lReg > 0"
                                    cx="80"
                                    cy="80"
                                    r="64"
                                    fill="none"
                                    stroke-width="13"
                                    stroke-linecap="round"
                                    class="stroke-emerald-500"
                                    :stroke-dasharray="`${anelloSingolo.geo.lReg.toFixed(1)} ${anelloSingolo.geo.circonferenza.toFixed(1)}`"
                                    :stroke-dashoffset="anelloSingolo.geo.offReg.toFixed(1)"
                                />
                                <circle
                                    v-if="anelloSingolo.geo.lAtt > 0"
                                    cx="80"
                                    cy="80"
                                    r="64"
                                    fill="none"
                                    stroke-width="13"
                                    stroke-linecap="round"
                                    class="stroke-amber-500"
                                    :stroke-dasharray="`${anelloSingolo.geo.lAtt.toFixed(1)} ${anelloSingolo.geo.circonferenza.toFixed(1)}`"
                                    :stroke-dashoffset="anelloSingolo.geo.offAtt.toFixed(1)"
                                />
                                <circle
                                    v-if="anelloSingolo.geo.lCrit > 0"
                                    cx="80"
                                    cy="80"
                                    r="64"
                                    fill="none"
                                    stroke-width="13"
                                    stroke-linecap="round"
                                    class="stroke-rose-500"
                                    :stroke-dasharray="`${anelloSingolo.geo.lCrit.toFixed(1)} ${anelloSingolo.geo.circonferenza.toFixed(1)}`"
                                    :stroke-dashoffset="anelloSingolo.geo.offCrit.toFixed(1)"
                                />
                            </svg>
                            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center tabular-nums">
                                <span class="text-2xl font-bold tracking-tight text-foreground">
                                    {{ anelloSingolo.geo.percRegolari }}%
                                </span>
                                <span class="text-xs text-muted-foreground">
                                    {{ anelloSingolo.ok }} / {{ anelloSingolo.totale }} aree ok
                                </span>
                            </div>
                        </div>

                        <div class="min-w-0 flex-1 space-y-1 text-xs">
                            <template v-for="item in checkupSingolo" :key="item.key">
                                <button
                                    v-if="item.anomalia"
                                    type="button"
                                    class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-md px-2 py-1 text-left transition-colors hover:bg-muted/60"
                                    @click="apriUrl(item.anomalia.url)"
                                >
                                    <span class="flex min-w-0 items-center gap-2 font-medium text-foreground">
                                        <span
                                            class="size-2 shrink-0 rounded-full"
                                            :class="item.statoArea === 'critico' ? 'bg-rose-500' : 'bg-amber-500'"
                                        />
                                        <span class="truncate">{{ item.nomeBreve }}</span>
                                    </span>
                                    <span
                                        class="shrink-0 font-semibold"
                                        :class="
                                            item.statoArea === 'critico'
                                                ? 'text-rose-600 dark:text-rose-400'
                                                : 'text-amber-700 dark:text-amber-300'
                                        "
                                    >
                                        {{ item.statoArea === 'critico' ? 'Critico →' : 'Attenzione →' }}
                                    </span>
                                </button>
                                <div v-else class="flex items-center justify-between gap-2 px-2 py-1">
                                    <span class="flex min-w-0 items-center gap-2 text-muted-foreground">
                                        <span class="size-2 shrink-0 rounded-full bg-emerald-500" />
                                        <span class="truncate">{{ item.nomeBreve }}</span>
                                    </span>
                                    <span class="shrink-0 text-muted-foreground">Ok</span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2 tabular-nums">
                        <div class="rounded-lg border border-border bg-muted/40 px-2.5 py-2">
                            <div class="text-xs text-muted-foreground">Riscossione</div>
                            <div class="mt-0.5 text-sm font-bold text-foreground">
                                {{ singoloCondominio.emesso_cents > 0 ? `${Math.round(singoloCondominio.riscossione)}%` : '—' }}
                            </div>
                        </div>
                        <div class="rounded-lg border border-border bg-muted/40 px-2.5 py-2">
                            <div class="text-xs text-muted-foreground">Liquidità</div>
                            <div
                                class="mt-0.5 text-sm font-bold"
                                :class="
                                    singoloCondominio.liquidita_cents < 0
                                        ? 'text-rose-600 dark:text-rose-400'
                                        : 'text-foreground'
                                "
                            >
                                {{ formatEuroCompatto(singoloCondominio.liquidita_cents) }}
                            </div>
                        </div>
                        <div class="rounded-lg border border-border bg-muted/40 px-2.5 py-2">
                            <div class="text-xs text-muted-foreground">Insoluto</div>
                            <div class="mt-0.5 text-sm font-bold text-foreground">
                                {{ formatEuroCompatto(singoloCondominio.insoluto_cents) }}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground">
                    <span>Check-up su 5 aree di controllo</span>
                    <button
                        type="button"
                        class="cursor-pointer font-semibold text-foreground underline underline-offset-2"
                        @click="apriUrl(singoloCondominio.gestionale_url)"
                    >
                        Apri gestionale →
                    </button>
                </div>
            </div>

            <!-- Stato di salute dello studio (tutti i condomini) -->
            <div
                v-else
                data-card-salute-studio
                class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
            >
                <div class="flex items-center justify-between gap-2 border-b border-border/60 px-5 py-3.5">
                    <div>
                        <h3 class="text-[15px] font-semibold text-foreground">Stato di salute dello studio</h3>
                        <p class="mt-0.5 text-xs text-muted-foreground tabular-nums">
                            {{ monitoraggio.riepilogo.totale_condomini }} fabbricati monitorati · {{ monitoraggio.riepilogo.verifiche_aperte }} verifiche aperte
                        </p>
                    </div>
                    <BadgeElenco
                        class="tabular-nums"
                        :class="classiStato('regolare').badge"
                    >
                        {{ anelloStudio.percRegolari }}% regolari
                    </BadgeElenco>
                </div>

                <div class="flex flex-1 flex-col justify-between gap-4 px-5 py-4">
                    <div class="flex items-center justify-center gap-6 py-1">
                        <div class="relative size-36 shrink-0">
                            <svg viewBox="0 0 160 160" class="size-full -rotate-90">
                                <circle cx="80" cy="80" r="64" fill="none" stroke-width="13" class="stroke-muted" />
                                <circle
                                    v-if="anelloStudio.lReg > 0"
                                    cx="80"
                                    cy="80"
                                    r="64"
                                    fill="none"
                                    stroke-width="13"
                                    stroke-linecap="round"
                                    class="stroke-emerald-500"
                                    :stroke-dasharray="`${anelloStudio.lReg.toFixed(1)} ${anelloStudio.circonferenza.toFixed(1)}`"
                                    :stroke-dashoffset="anelloStudio.offReg.toFixed(1)"
                                />
                                <circle
                                    v-if="anelloStudio.lAtt > 0"
                                    cx="80"
                                    cy="80"
                                    r="64"
                                    fill="none"
                                    stroke-width="13"
                                    stroke-linecap="round"
                                    class="stroke-amber-500"
                                    :stroke-dasharray="`${anelloStudio.lAtt.toFixed(1)} ${anelloStudio.circonferenza.toFixed(1)}`"
                                    :stroke-dashoffset="anelloStudio.offAtt.toFixed(1)"
                                />
                                <circle
                                    v-if="anelloStudio.lCrit > 0"
                                    cx="80"
                                    cy="80"
                                    r="64"
                                    fill="none"
                                    stroke-width="13"
                                    stroke-linecap="round"
                                    class="stroke-rose-500"
                                    :stroke-dasharray="`${anelloStudio.lCrit.toFixed(1)} ${anelloStudio.circonferenza.toFixed(1)}`"
                                    :stroke-dashoffset="anelloStudio.offCrit.toFixed(1)"
                                />
                            </svg>
                            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center tabular-nums">
                                <span class="text-2xl font-bold tracking-tight text-foreground">{{ anelloStudio.percRegolari }}%</span>
                                <span class="text-xs text-muted-foreground">
                                    {{ monitoraggio.riepilogo.regolari }} / {{ monitoraggio.riepilogo.totale_condomini }} ok
                                </span>
                            </div>
                        </div>

                        <div class="flex-1 space-y-2 tabular-nums">
                            <button
                                type="button"
                                data-legenda-monitoraggio="regolare"
                                class="flex w-full cursor-pointer items-center justify-between rounded-lg px-2 py-1.5 text-xs transition-colors"
                                :class="filtroStato === 'regolare' ? 'bg-muted' : 'hover:bg-muted/50'"
                                @click="alternaFiltroDaLegenda('regolare')"
                            >
                                <span class="flex items-center gap-2 font-medium text-foreground">
                                    <span class="size-2 rounded-full bg-emerald-500" />
                                    Regolari
                                </span>
                                <span class="font-semibold text-foreground">
                                    {{ monitoraggio.riepilogo.regolari }}
                                    <span class="font-normal text-muted-foreground">({{ anelloStudio.percRegolari }}%)</span>
                                </span>
                            </button>

                            <button
                                type="button"
                                data-legenda-monitoraggio="attenzione"
                                class="flex w-full cursor-pointer items-center justify-between rounded-lg px-2 py-1.5 text-xs transition-colors"
                                :class="filtroStato === 'attenzione' ? 'bg-muted' : 'hover:bg-muted/50'"
                                @click="alternaFiltroDaLegenda('attenzione')"
                            >
                                <span class="flex items-center gap-2 font-medium text-foreground">
                                    <span class="size-2 rounded-full bg-amber-500" />
                                    Attenzione
                                </span>
                                <span class="font-semibold text-foreground">
                                    {{ monitoraggio.riepilogo.attenzione }}
                                    <span class="font-normal text-muted-foreground">({{ anelloStudio.percAttenzione }}%)</span>
                                </span>
                            </button>

                            <button
                                type="button"
                                data-legenda-monitoraggio="critico"
                                class="flex w-full cursor-pointer items-center justify-between rounded-lg px-2 py-1.5 text-xs transition-colors"
                                :class="filtroStato === 'critico' ? 'bg-muted' : 'hover:bg-muted/50'"
                                @click="alternaFiltroDaLegenda('critico')"
                            >
                                <span class="flex items-center gap-2 font-medium text-foreground">
                                    <span class="size-2 rounded-full bg-rose-500" />
                                    Critici
                                </span>
                                <span class="font-semibold text-foreground">
                                    {{ monitoraggio.riepilogo.critici }}
                                    <span class="font-normal text-muted-foreground">({{ anelloStudio.percCritici }}%)</span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- I criteri per livello, col pallino della legenda e un criterio per pastiglia: allineati a sinistra e mai spezzati a metà
                         («15 gg» non va più a capo da solo). Vincenzo, 19/12. -->
                    <div data-criteri-monitoraggio class="space-y-2.5 rounded-lg border border-border bg-muted/40 p-3 text-xs">
                        <div class="font-semibold text-foreground">Criteri di classificazione</div>
                        <div v-for="livello in CRITERI_DI_CLASSIFICAZIONE" :key="livello.stato" :data-criteri-livello="livello.stato" class="space-y-1.5">
                            <div class="flex items-center gap-2 font-medium text-foreground">
                                <span :class="['size-2 rounded-full', livello.pallino]" aria-hidden="true" />
                                {{ livello.titolo }}
                            </div>
                            <ul class="flex flex-wrap gap-1">
                                <li
                                    v-for="criterio in livello.criteri"
                                    :key="criterio"
                                    class="rounded-md border border-border bg-card px-1.5 py-0.5 whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    {{ criterio }}
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground">
                    Clicca una voce della legenda per filtrare l'elenco qui sotto.
                </div>
            </div>
        </section>

        <!-- TABELLA CONDOMINI MONITORATI (Soluzione A: colonne allineate + badge area fisse + pulsanti slate compatti) -->
        <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-3.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <div>
                        <h3 class="text-[15px] font-semibold text-foreground">Condomini monitorati</h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Clicca una singola anomalia o il pulsante a destra per aprire subito il modulo competente
                        </p>
                    </div>
                    <button
                        v-if="areaMetaAttiva"
                        type="button"
                        class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md border border-border bg-muted/60 px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                        @click="togliArea()"
                    >
                        <span>Area: {{ areaMetaAttiva.titolo }}</span>
                        <X class="size-3.5" />
                    </button>
                </div>

                <div
                    v-if="!singoloCondominio"
                    class="inline-flex gap-0.5 tabular-nums"
                    v-sfuma-ai-bordi :class="BARRA_SCHEDE"
                >
                    <button
                        v-for="tab in [
                            { k: 'attenzionati' as const, l: 'Da verificare', c: conteggioDaVerificare },
                            { k: 'critico' as const, l: 'Critici', c: monitoraggio.riepilogo.critici },
                            { k: 'attenzione' as const, l: 'Attenzione', c: monitoraggio.riepilogo.attenzione },
                            { k: 'tutti' as const, l: 'Tutti', c: monitoraggio.riepilogo.totale_condomini },
                        ]"
                        :key="tab.k"
                        type="button"
                        :data-filtro-monitoraggio="tab.k"
                        class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md px-2.5 font-medium transition-colors"
                        :aria-pressed="filtroStato === tab.k ? 'true' : 'false'"
                        :class="classiScheda(filtroStato === tab.k)"
                        @click="scegliFiltroStato(tab.k)"
                    >
                        <span>{{ tab.l }}</span>
                        <span
                            class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-md px-1 text-[11px] leading-none font-semibold tabular-nums"
                            :class="classiNumeroScheda(filtroStato === tab.k)"
                        >
                            {{ tab.c }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- Sul telefono ogni condominio è una scheda: nome e stato, riscosso e cassa con il pulsante, sotto le anomalie per intero. -->
            <div v-if="condominiVisibili.length > 0" class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-[13px] tabular-nums max-md:block">
                    <thead class="max-md:hidden">
                        <tr class="border-b border-border bg-muted/30 text-xs font-medium text-muted-foreground">
                            <th class="px-5 py-2.5">Condominio</th>
                            <th class="px-4 py-2.5">Stato</th>
                            <th class="px-4 py-2.5 text-right">Risc. / Cassa</th>
                            <th class="px-4 py-2.5">Anomalie rilevate</th>
                            <th class="px-5 py-2.5 text-right">Intervento</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60 max-md:block">
                        <tr
                            v-for="c in condominiVisibili"
                            :key="c.id"
                            :data-riga-monitoraggio="c.id"
                            class="align-middle transition-colors hover:bg-muted/40 max-md:grid max-md:grid-cols-[minmax(0,1fr)_auto] max-md:items-center max-md:gap-x-3 max-md:gap-y-2.5 max-md:px-5 max-md:py-4"
                        >
                            <td class="min-w-[230px] px-5 py-3.5 max-md:min-w-0 max-md:p-0">
                                <div class="leading-snug font-semibold whitespace-nowrap text-foreground max-md:whitespace-normal">{{ c.nome }}</div>
                                <div class="mt-0.5 text-xs text-muted-foreground">{{ c.unita }} unità</div>
                            </td>
                            <td class="w-[115px] px-4 py-3.5 max-md:w-auto max-md:self-start max-md:p-0 max-md:text-right">
                                <BadgeElenco
                                    :class="classiStato(c.stato).badge"
                                >
                                    <span class="size-1.5 rounded-full" :class="classiStato(c.stato).dot" />
                                    {{ classiStato(c.stato).label }}
                                </BadgeElenco>
                            </td>
                            <td class="w-[130px] px-4 py-3.5 text-right whitespace-nowrap max-md:w-auto max-md:p-0 max-md:text-left">
                                <div class="text-xs font-semibold text-foreground">
                                    {{ c.emesso_cents > 0 ? `${Math.round(c.riscossione)}% riscosso` : 'Nessuna rata' }}
                                </div>
                                <div
                                    class="mt-0.5 text-xs"
                                    :class="
                                        c.liquidita_cents < 0
                                            ? 'font-semibold text-rose-600 dark:text-rose-400'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <span class="md:hidden">In cassa </span>{{ formatEuroCents(c.liquidita_cents) }}
                                </div>
                            </td>
                            <td class="px-4 py-3.5 max-md:order-last max-md:col-span-2 max-md:p-0">
                                <span
                                    v-if="c.anomalie.length === 0"
                                    class="inline-flex items-center gap-2 text-xs text-muted-foreground"
                                >
                                    <span class="size-1.5 rounded-full bg-emerald-500" />
                                    Nessuna criticità rilevata
                                </span>
                                <div v-else class="space-y-1.5">
                                    <button
                                        v-for="(an, idx) in c.anomalie"
                                        :key="`${c.id}-${an.area}-${idx}`"
                                        type="button"
                                        class="group/row flex w-full cursor-pointer items-center gap-2.5 rounded-md py-0.5 text-left text-xs transition-colors max-md:items-start"
                                        @click="apriUrl(an.url)"
                                    >
                                        <span
                                            class="inline-flex w-[110px] shrink-0 items-center gap-1.5 rounded-md border px-2 py-0.5 font-semibold whitespace-nowrap text-foreground"
                                            :class="
                                                areaAttiva === an.area
                                                    ? 'border-foreground bg-muted/80 ring-1 ring-foreground'
                                                    : 'border-border bg-muted/40'
                                            "
                                        >
                                            <span
                                                class="size-1.5 shrink-0 rounded-full"
                                                :class="an.gravita === 'critico' ? 'bg-rose-500' : 'bg-amber-500'"
                                            />
                                            <span>{{ an.label }}</span>
                                        </span>
                                        <span class="min-w-0 truncate text-muted-foreground group-hover/row:underline group-hover/row:underline-offset-2 max-md:pt-0.5 max-md:whitespace-normal">
                                            {{ an.testo }}
                                        </span>
                                        <ArrowRight class="size-3.5 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover/row:opacity-80 max-md:hidden" />
                                    </button>
                                </div>
                            </td>
                            <td class="w-[140px] px-5 py-3.5 text-right whitespace-nowrap max-md:w-auto max-md:p-0">
                                <button
                                    type="button"
                                    :data-azione-monitoraggio="c.id"
                                    class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md border border-neutral-200/90 bg-neutral-100 px-2.5 text-[11.5px] font-semibold whitespace-nowrap text-neutral-800 transition-colors hover:border-neutral-900 hover:bg-neutral-900 hover:text-white dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:border-neutral-100 dark:hover:bg-neutral-100 dark:hover:text-neutral-950"
                                    @click="apriUrl(c.azione_principale.url)"
                                >
                                    <span>{{ c.azione_principale.label }}</span>
                                    <ArrowRight class="size-3.5" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-else data-stato-vuoto-monitoraggio class="p-5">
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
        </section>
    </div>
</template>
