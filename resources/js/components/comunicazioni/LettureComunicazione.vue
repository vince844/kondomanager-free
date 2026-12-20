<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { CheckCircle2, ChevronLeft, ChevronRight, EyeOff, Filter, Users } from 'lucide-vue-next';
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card';
import type { LetturePannello, RigaLetturaPannello } from '@/types/comunicazioni';

defineOptions({
    name: 'LettureComunicazione',
});

type FiltroKpi = 'aperte' | 'confermate' | 'senza_accesso' | null;

const props = withDefaults(
    defineProps<{
        letture: LetturePannello;
        senzaCard?: boolean;
    }>(),
    {
        senzaCard: false,
    },
);

const soloChiManca = ref(false);
const filtroKpi = ref<FiltroKpi>(null);
const pagina = ref(1);
const RIGHE_PER_PAGINA = 25;

const totaleDestinatari = computed(() => props.letture?.riassunto?.destinatari ?? 0);
const haRighe = computed(() => (props.letture?.righe?.length ?? 0) > 0);

const percentualeAperte = computed(() => {
    const tot = totaleDestinatari.value;
    if (tot <= 0) return 0;
    return Math.min(100, Math.round(((props.letture?.riassunto?.aperte ?? 0) / tot) * 100));
});

const percentualeConfermate = computed(() => {
    const tot = totaleDestinatari.value;
    if (tot <= 0) return 0;
    return Math.min(100, Math.round(((props.letture?.riassunto?.prese_visione ?? 0) / tot) * 100));
});

const righeFiltrate = computed<RigaLetturaPannello[]>(() => {
    const elenco = props.letture?.righe ?? [];
    if (filtroKpi.value === 'aperte') {
        return elenco.filter((r) => r.stato === 'aperta' || r.stato === 'presa_visione');
    }
    if (filtroKpi.value === 'confermate') {
        return elenco.filter((r) => r.stato === 'presa_visione');
    }
    if (filtroKpi.value === 'senza_accesso') {
        return elenco.filter((r) => r.stato === 'senza_accesso');
    }
    if (soloChiManca.value) {
        return elenco.filter((r) => r.manca);
    }
    return elenco;
});

const totalePagine = computed(() => {
    return Math.max(1, Math.ceil(righeFiltrate.value.length / RIGHE_PER_PAGINA));
});

const righePaginata = computed<RigaLetturaPannello[]>(() => {
    const inizio = (pagina.value - 1) * RIGHE_PER_PAGINA;
    return righeFiltrate.value.slice(inizio, inizio + RIGHE_PER_PAGINA);
});

const haFiltroAttivo = computed(() => soloChiManca.value || filtroKpi.value !== null);

function toggleFiltro() {
    soloChiManca.value = !soloChiManca.value;
    if (soloChiManca.value) {
        filtroKpi.value = null;
    }
    pagina.value = 1;
}

function toggleFiltroKpi(chiave: Exclude<FiltroKpi, null>) {
    if (!haRighe.value) return;
    filtroKpi.value = filtroKpi.value === chiave ? null : chiave;
    if (filtroKpi.value !== null) {
        soloChiManca.value = false;
    }
    pagina.value = 1;
}

function azzeraFiltri() {
    filtroKpi.value = null;
    soloChiManca.value = false;
    pagina.value = 1;
}

watch(
    () => props.letture,
    () => {
        pagina.value = 1;
    },
);

function etichettaStato(riga: RigaLetturaPannello): string {
    if (riga.stato === 'presa_visione') {
        return trans('comunicazioni.readings.status_acknowledged', {
            date: riga.presa_visione?.il ?? '',
            time: riga.presa_visione?.alle ?? '',
        });
    }
    if (riga.stato === 'aperta') {
        return trans('comunicazioni.readings.status_opened', {
            date: riga.aperta?.il ?? '',
            time: riga.aperta?.alle ?? '',
        });
    }
    if (riga.stato === 'senza_accesso') {
        return trans('comunicazioni.readings.status_no_access');
    }
    if (riga.stato === 'non_confermata') {
        return trans('comunicazioni.readings.status_not_acknowledged');
    }
    if (riga.stato === 'non_aperta') {
        return trans('comunicazioni.readings.status_not_opened');
    }
    return riga.stato;
}

function colorePallino(stato: string): string {
    if (stato === 'presa_visione') return 'bg-emerald-500';
    if (stato === 'aperta') return 'bg-sky-500';
    return 'bg-slate-400 dark:bg-zinc-500';
}
</script>

<template>
    <component :is="senzaCard ? 'div' : Card" data-riquadro="letture" :class="senzaCard ? 'space-y-4' : 'shadow-none'">
        <CardHeader v-if="!senzaCard" class="pb-3">
            <div class="space-y-1">
                <CardTitle class="text-base font-semibold text-foreground">
                    {{ trans('comunicazioni.readings.title') }}
                </CardTitle>
                <p class="text-xs text-muted-foreground">
                    {{ trans('comunicazioni.readings.no_legal_value') }}
                </p>
            </div>
        </CardHeader>
        <div v-else class="sr-only">
            {{ trans('comunicazioni.readings.title') }} — {{ trans('comunicazioni.readings.no_legal_value') }}
        </div>

        <component :is="senzaCard ? 'div' : CardContent" :class="senzaCard ? 'space-y-3.5' : 'space-y-4 pt-2'">
            <div
                v-if="!props.letture?.attive"
                class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border px-6 py-8 text-center"
            >
                <div class="mb-3 flex size-10 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-2xs">
                    <EyeOff class="size-5" aria-hidden="true" />
                </div>
                <p class="text-sm font-semibold text-foreground">
                    {{ trans('comunicazioni.readings.title') }}
                </p>
                <p data-letture="come-attivarle" class="mt-1 max-w-md text-xs leading-relaxed text-muted-foreground">
                    {{ trans('comunicazioni.readings.how_to_enable') }}
                </p>
            </div>

            <template v-else>
                <!-- Card KPI cliccabili come filtri rapidi -->
                <div data-letture="riassunto" class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <button
                        v-if="props.letture.registra_aperture || (props.letture.riassunto && props.letture.riassunto.aperte > 0)"
                        type="button"
                        data-letture="riassunto-aperte"
                        data-filtro-kpi="aperte"
                        :aria-pressed="filtroKpi === 'aperte' ? 'true' : 'false'"
                        :disabled="!haRighe"
                        class="w-full cursor-pointer rounded-lg border px-3 py-2.5 text-left transition-all disabled:cursor-default disabled:opacity-75"
                        :class="
                            filtroKpi === 'aperte'
                                ? 'border-foreground bg-card ring-1 ring-foreground'
                                : 'border-border bg-muted/30 hover:border-foreground/30 hover:bg-card'
                        "
                        @click="toggleFiltroKpi('aperte')"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs leading-snug text-muted-foreground tabular-nums">
                                {{
                                    trans('comunicazioni.readings.summary_opened', {
                                        count: props.letture.riassunto?.aperte ?? 0,
                                        total: totaleDestinatari,
                                    })
                                }}
                            </span>
                            <span
                                v-if="filtroKpi === 'aperte'"
                                class="size-1.5 shrink-0 rounded-full bg-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <p class="mt-1 text-base font-bold text-foreground tabular-nums">
                            {{ props.letture.riassunto?.aperte ?? 0 }}/{{ totaleDestinatari }}
                        </p>
                        <div class="mt-1.5 h-1 w-full overflow-hidden rounded-full bg-muted">
                            <div
                                class="h-full rounded-full bg-sky-500 transition-all"
                                :style="{ width: `${percentualeAperte}%` }"
                            />
                        </div>
                    </button>

                    <button
                        v-if="props.letture.chiedi_presa_visione || (props.letture.riassunto && props.letture.riassunto.prese_visione > 0)"
                        type="button"
                        data-letture="riassunto-prese-visione"
                        data-filtro-kpi="confermate"
                        :aria-pressed="filtroKpi === 'confermate' ? 'true' : 'false'"
                        :disabled="!haRighe"
                        class="w-full cursor-pointer rounded-lg border px-3 py-2.5 text-left transition-all disabled:cursor-default disabled:opacity-75"
                        :class="
                            filtroKpi === 'confermate'
                                ? 'border-foreground bg-card ring-1 ring-foreground'
                                : 'border-border bg-muted/30 hover:border-foreground/30 hover:bg-card'
                        "
                        @click="toggleFiltroKpi('confermate')"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs leading-snug text-muted-foreground tabular-nums">
                                {{
                                    trans('comunicazioni.readings.summary_acknowledged', {
                                        count: props.letture.riassunto?.prese_visione ?? 0,
                                        total: totaleDestinatari,
                                    })
                                }}
                            </span>
                            <span
                                v-if="filtroKpi === 'confermate'"
                                class="size-1.5 shrink-0 rounded-full bg-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <p class="mt-1 text-base font-bold text-foreground tabular-nums">
                            {{ props.letture.riassunto?.prese_visione ?? 0 }}/{{ totaleDestinatari }}
                        </p>
                        <div class="mt-1.5 h-1 w-full overflow-hidden rounded-full bg-muted">
                            <div
                                class="h-full rounded-full bg-emerald-500 transition-all"
                                :style="{ width: `${percentualeConfermate}%` }"
                            />
                        </div>
                    </button>

                    <button
                        v-if="props.letture.riassunto && props.letture.riassunto.senza_accesso > 0"
                        type="button"
                        data-letture="riassunto-senza-accesso"
                        data-filtro-kpi="senza_accesso"
                        :aria-pressed="filtroKpi === 'senza_accesso' ? 'true' : 'false'"
                        :disabled="!haRighe"
                        class="w-full cursor-pointer rounded-lg border px-3 py-2.5 text-left transition-all disabled:cursor-default disabled:opacity-75"
                        :class="
                            filtroKpi === 'senza_accesso'
                                ? 'border-foreground bg-card ring-1 ring-foreground'
                                : 'border-border bg-muted/30 hover:border-foreground/30 hover:bg-card'
                        "
                        @click="toggleFiltroKpi('senza_accesso')"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs leading-snug text-muted-foreground tabular-nums">
                                {{
                                    trans('comunicazioni.readings.summary_no_access', {
                                        count: props.letture.riassunto.senza_accesso,
                                    })
                                }}
                            </span>
                            <span
                                v-if="filtroKpi === 'senza_accesso'"
                                class="size-1.5 shrink-0 rounded-full bg-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <p class="mt-1 text-base font-bold text-foreground tabular-nums">
                            {{ props.letture.riassunto.senza_accesso }}
                        </p>
                    </button>
                </div>

                <p
                    v-if="!props.letture.registra_aperture && props.letture.riassunto && props.letture.riassunto.aperte > 0"
                    data-letture="aperture-spente"
                    class="rounded-lg border border-amber-200 bg-amber-50/80 px-3 py-2 text-xs text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/35 dark:text-amber-300"
                >
                    {{ trans('comunicazioni.readings.tracking_off_note') }}
                </p>

                <div
                    v-if="props.letture.riassunto && props.letture.riassunto.destinatari === 0"
                    class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border px-6 py-8 text-center"
                >
                    <div class="mb-3 flex size-10 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-2xs">
                        <Users class="size-5" aria-hidden="true" />
                    </div>
                    <p data-letture="nessun-destinatario" class="max-w-md text-xs leading-relaxed text-muted-foreground">
                        {{ trans('comunicazioni.readings.no_recipients') }}
                    </p>
                </div>

                <div v-else class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            <span v-if="haFiltroAttivo" class="tabular-nums">
                                {{ righeFiltrate.length }}/{{ props.letture.righe.length }}
                            </span>
                            <button
                                v-if="haFiltroAttivo"
                                type="button"
                                data-azione="azzera-filtro-letture"
                                class="cursor-pointer font-semibold text-foreground underline underline-offset-2 hover:opacity-80"
                                @click="azzeraFiltri"
                            >
                                Mostra tutti
                            </button>
                            <span v-else-if="senzaCard">
                                {{ trans('comunicazioni.readings.no_legal_value') }}
                            </span>
                        </div>

                        <button
                            type="button"
                            data-filtro="chi-manca"
                            :aria-pressed="soloChiManca ? 'true' : 'false'"
                            class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-colors"
                            :class="
                                soloChiManca
                                    ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                    : 'border-border bg-card text-foreground hover:bg-muted/60'
                            "
                            @click="toggleFiltro"
                        >
                            <Filter class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ trans('comunicazioni.readings.filter_missing') }}</span>
                        </button>
                    </div>

                    <div
                        v-if="soloChiManca && righeFiltrate.length === 0"
                        class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border px-6 py-7 text-center"
                    >
                        <div class="mb-2.5 flex size-10 items-center justify-center rounded-xl border border-border bg-card text-emerald-600 shadow-2xs dark:text-emerald-400">
                            <CheckCircle2 class="size-5" aria-hidden="true" />
                        </div>
                        <p data-letture="nessuno-manca" class="text-sm font-semibold text-foreground">
                            {{ trans('comunicazioni.readings.nobody_missing') }}
                        </p>
                    </div>

                    <div
                        v-else-if="filtroKpi !== null && righeFiltrate.length === 0"
                        class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border px-6 py-7 text-center"
                    >
                        <div class="mb-2.5 flex size-10 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-2xs">
                            <Filter class="size-5" aria-hidden="true" />
                        </div>
                        <p data-letture="nessun-risultato-filtro" class="text-xs text-muted-foreground">
                            Nessun destinatario corrisponde a questo filtro.
                        </p>
                    </div>

                    <div
                        v-else-if="righeFiltrate.length > 0"
                        class="divide-y divide-border/70 overflow-hidden rounded-lg border border-border bg-card"
                    >
                        <div
                            v-for="riga in righePaginata"
                            :key="riga.anagrafica_id"
                            data-lettura-riga
                            :data-stato="riga.stato"
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-xs"
                        >
                            <span class="min-w-0 truncate font-medium text-foreground">
                                {{ riga.nome }}
                            </span>
                            <span
                                class="inline-flex shrink-0 items-center gap-1.5 tabular-nums"
                                :class="
                                    riga.stato === 'presa_visione'
                                        ? 'font-medium text-emerald-700 dark:text-emerald-400'
                                        : 'text-muted-foreground'
                                "
                            >
                                <span
                                    class="size-1.5 shrink-0 rounded-full"
                                    :class="colorePallino(riga.stato)"
                                    aria-hidden="true"
                                />
                                <span>{{ etichettaStato(riga) }}</span>
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="righeFiltrate.length > 25"
                        data-letture="pagine"
                        class="flex items-center justify-between gap-2 pt-1"
                    >
                        <button
                            type="button"
                            data-letture="pagina-precedente"
                            :disabled="pagina === 1"
                            class="inline-flex h-[30px] cursor-pointer items-center gap-1 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="pagina--"
                        >
                            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ trans('comunicazioni.readings.previous') }}</span>
                        </button>
                        <span data-letture="pagina" class="text-xs text-muted-foreground tabular-nums">
                            {{ trans('comunicazioni.readings.page', { page: pagina, pages: totalePagine }) }}
                        </span>
                        <button
                            type="button"
                            data-letture="pagina-successiva"
                            :disabled="pagina === totalePagine"
                            class="inline-flex h-[30px] cursor-pointer items-center gap-1 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="pagina++"
                        >
                            <span>{{ trans('comunicazioni.readings.next') }}</span>
                            <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </template>
        </component>
    </component>
</template>
