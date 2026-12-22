<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Lock, Megaphone, Plus, Search, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import { useCaricamentoVisibile } from '@/composables/useTabellaServer';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import AzioniInBloccoComunicazioni from '@/components/comunicazioni/AzioniInBloccoComunicazioni.vue';
import CardComunicazioneStudio from '@/components/comunicazioni/CardComunicazioneStudio.vue';
import CassettoDestinatariComunicazione from '@/components/comunicazioni/CassettoDestinatariComunicazione.vue';
import GuidaDellaBachecaStudio from '@/components/comunicazioni/GuidaDellaBachecaStudio.vue';
import type { StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import { usePermission } from '@/composables/permissions';
import { useCondomini } from '@/composables/useCondomini';
import { useSceltaElenco } from '@/composables/useSceltaElenco';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Comunicazione, ConteggiStatoComunicazioni, PriorityValue, Stats } from '@/types/comunicazioni';
import type { Flash } from '@/types/flash';
import type { PaginationMeta } from '@/types/pagination';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

type SchedaStato = 'all' | 'published' | 'scheduled' | 'draft' | 'pending';
type ChiaveOrdine = 'recenti' | 'priorita' | 'letture';

interface OpzioneSelect {
    value: string;
    label: string;
}

interface FiltriServer {
    subject?: string | null;
    priority?: string[] | null;
    condominio_id?: Array<string | number> | null;
    visibility?: string[] | null;
    solo_private?: boolean | number | string | null;
}

const props = withDefaults(
    defineProps<{
        comunicazioni: Comunicazione[];
        stats: Stats;
        conteggi_stato?: ConteggiStatoComunicazioni;
        meta: PaginationMeta;
        filters?: FiltriServer;
        sort?: string | null;
        direction?: string | null;
        /** Il portale dei condòmini: spento, «Approva» in blocco le lascia bozze e non manda nessuna email. */
        portale?: StatoDelPortale | null;
    }>(),
    {
        conteggi_stato: undefined,
        filters: () => ({}),
        sort: null,
        direction: null,
        portale: null,
    },
);

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { generateRoute, hasPermission } = usePermission();
const { condomini, isLoading: caricamentoCondomini, loadCondomini } = useCondomini();

const breadcrumbs: never[] = [];
const guidaAperta = ref(false);
const cassettoDestinatariAperto = ref(false);
const comunicazioneDestinatari = ref<Comunicazione | null>(null);

function statoInizialeDaFiltri(): SchedaStato {
    const vis = props.filters?.visibility ?? [];
    for (const candidato of ['published', 'scheduled', 'draft', 'pending'] as const) {
        if (vis.includes(candidato)) {
            return candidato;
        }
    }

    return 'all';
}

function ordineIniziale(): ChiaveOrdine {
    if (props.sort === 'priority') {
        return 'priorita';
    }
    if (props.sort === 'letture') {
        return 'letture';
    }

    return 'recenti';
}

const statoAttivo = ref<SchedaStato>(statoInizialeDaFiltri());
const prioritaAttiva = ref<PriorityValue | null>(
    (props.filters?.priority?.[0] as PriorityValue | undefined) ?? null,
);
const condominioSelezionato = ref<string | null>(
    props.filters?.condominio_id?.[0] !== undefined ? String(props.filters.condominio_id[0]) : null,
);
const soloPrivate = ref<boolean>(
    Boolean(props.filters?.solo_private) || (props.filters?.visibility ?? []).includes('private'),
);
const ricerca = ref<string>(props.filters?.subject ?? '');
const ordineAttivo = ref<ChiaveOrdine>(ordineIniziale());
const inCaricamento = ref(false);
// L'icona del caricamento al posto delle righe, solo se l'attesa si allunga (12/12/2026, decisione 1345): una risposta preparata o veloce non la fa comparire.
// Con l'elenco vuoto c'è già lo scheletro delle righe, e l'icona non si aggiunge.
const caricamentoVisibile = useCaricamentoVisibile(inCaricamento);

const opzioniOrdine = computed<OpzioneSelect[]>(() => [
    { value: 'recenti', label: 'Più recenti' },
    { value: 'priorita', label: 'Priorità decrescente' },
    { value: 'letture', label: 'Più lette' },
]);

const conteggi = computed<ConteggiStatoComunicazioni>(() => {
    if (props.conteggi_stato) {
        return props.conteggi_stato;
    }

    const totale = (props.stats?.urgente ?? 0) + (props.stats?.alta ?? 0) + (props.stats?.media ?? 0) + (props.stats?.bassa ?? 0);
    return {
        tutte: totale,
        pubblicate: 0,
        programmate: 0,
        bozze: 0,
        da_approvare: 0,
    };
});

const schedeStato = computed(() => [
    { chiave: 'all' as const, etichetta: 'Tutte', numero: conteggi.value.tutte, evidenzia: false },
    { chiave: 'published' as const, etichetta: 'Pubblicate', numero: conteggi.value.pubblicate, evidenzia: false },
    { chiave: 'scheduled' as const, etichetta: 'Programmate', numero: conteggi.value.programmate, evidenzia: false },
    { chiave: 'draft' as const, etichetta: 'Bozze', numero: conteggi.value.bozze, evidenzia: false },
    {
        chiave: 'pending' as const,
        etichetta: 'Da approvare',
        numero: conteggi.value.da_approvare,
        evidenzia: conteggi.value.da_approvare > 0,
    },
]);

const kpiPriorita = computed<Array<{ chiave: PriorityValue; etichetta: string; pallino: string; numero: number }>>(() => [
    { chiave: 'urgente', etichetta: 'Urgenti', pallino: 'bg-red-500', numero: props.stats?.urgente ?? 0 },
    { chiave: 'alta', etichetta: 'Priorità alta', pallino: 'bg-amber-500', numero: props.stats?.alta ?? 0 },
    { chiave: 'media', etichetta: 'Priorità media', pallino: 'bg-sky-500', numero: props.stats?.media ?? 0 },
    { chiave: 'bassa', etichetta: 'Priorità bassa', pallino: 'bg-emerald-500', numero: props.stats?.bassa ?? 0 },
]);

const haFiltriAttivi = computed(
    () =>
        statoAttivo.value !== 'all' ||
        prioritaAttiva.value !== null ||
        condominioSelezionato.value !== null ||
        soloPrivate.value ||
        ricerca.value.trim() !== '',
);

const puoCreare = computed(() => hasPermission([Permission.CREATE_COMUNICAZIONI]));
const urlCrea = computed(() => route(generateRoute('comunicazioni.create')));

interface OverrideParametri {
    stato?: SchedaStato;
    priorita?: PriorityValue | null;
    soloPrivate?: boolean;
    perPage?: number;
}

const PROPS_ELENCO = ['comunicazioni', 'meta', 'filters', 'sort', 'direction'];
const TAG_CACHE_ELENCO = 'comunicazioni-elenco';

function parametriRichiesta(pagina: number = 1, override: OverrideParametri = {}): Record<string, unknown> {
    const sortMap: Record<ChiaveOrdine, { sort: string; direction: 'desc' }> = {
        recenti: { sort: 'created_at', direction: 'desc' },
        priorita: { sort: 'priority', direction: 'desc' },
        letture: { sort: 'letture', direction: 'desc' },
    };

    const stato = override.stato !== undefined ? override.stato : statoAttivo.value;
    const priorita = override.priorita !== undefined ? override.priorita : prioritaAttiva.value;
    const privateFlag = override.soloPrivate !== undefined ? override.soloPrivate : soloPrivate.value;
    const perPage = override.perPage ?? props.meta?.per_page;

    const params: Record<string, unknown> = {
        page: pagina,
        ...sortMap[ordineAttivo.value],
    };

    if (perPage && perPage > 0) {
        params.per_page = perPage;
    }

    if (ricerca.value.trim() !== '') {
        params.subject = ricerca.value.trim();
    }
    if (priorita) {
        params.priority = [priorita];
    }
    if (condominioSelezionato.value) {
        params.condominio_id = [condominioSelezionato.value];
    }
    if (stato !== 'all') {
        params.visibility = [stato];
    }
    if (privateFlag) {
        params.solo_private = 1;
    }

    return params;
}

function precaricaVista(pagina: number = 1, override: OverrideParametri = {}): void {
    router.prefetch?.(
        route(generateRoute('comunicazioni.index')),
        {
            method: 'get',
            data: parametriRichiesta(pagina, override) as never,
            only: PROPS_ELENCO,
        },
        {
            cacheFor: '30s',
            cacheTags: TAG_CACHE_ELENCO,
        },
    );
}

let sequenzaRichiesta = 0;

function applicaFiltri(pagina: number = 1, override: OverrideParametri = {}): void {
    const idRichiesta = ++sequenzaRichiesta;
    inCaricamento.value = true;
    router.get(route(generateRoute('comunicazioni.index')), parametriRichiesta(pagina, override) as never, {
        only: PROPS_ELENCO,
        preserveState: true,
        preserveScroll: true,
        replace: true,
        showProgress: false,
        ...(override.perPage !== undefined ? { invalidateCacheTags: [TAG_CACHE_ELENCO] } : {}),
        onFinish: () => {
            if (idRichiesta === sequenzaRichiesta) {
                inCaricamento.value = false;
            }
        },
    });
}

function cambiaRighePerPagina(righe: number): void {
    applicaFiltri(1, { perPage: righe });
}

function scegliStato(nuovo: SchedaStato): void {
    if (statoAttivo.value === nuovo) {
        return;
    }
    statoAttivo.value = nuovo;
    applicaFiltri(1);
}

function alternaPriorita(chiave: PriorityValue): void {
    prioritaAttiva.value = prioritaAttiva.value === chiave ? null : chiave;
    applicaFiltri(1);
}

function alternaSoloPrivate(): void {
    soloPrivate.value = !soloPrivate.value;
    applicaFiltri(1);
}

function cambiaCondominio(valore: string | null): void {
    condominioSelezionato.value = valore || null;
    applicaFiltri(1);
}

function cambiaOrdine(valore: ChiaveOrdine | null): void {
    ordineAttivo.value = valore || 'recenti';
    applicaFiltri(1);
}

function azzeraFiltri(): void {
    statoAttivo.value = 'all';
    prioritaAttiva.value = null;
    condominioSelezionato.value = null;
    soloPrivate.value = false;
    ricerca.value = '';
    applicaFiltri(1);
}

function apriDestinatari(comunicazione: Comunicazione): void {
    comunicazioneDestinatari.value = comunicazione;
    cassettoDestinatariAperto.value = true;
}

watchDebounced(
    ricerca,
    (nuovo, vecchio) => {
        if (nuovo !== vecchio) {
            applicaFiltri(1);
        }
    },
    { debounce: 300 },
);

// ── Le azioni in blocco (decisione 946) ──────────────────────────────────────────────────────────────────────────────
// Come le azioni della card: tornano l'elenco, i numeri delle schede e il messaggio, e la cache dei precaricamenti si butta.
const PROPS_DOPO_AZIONE = ['comunicazioni', 'meta', 'stats', 'conteggi_stato', 'flash', 'inbox_count'];
const { scelti, scelte, inCorso: azioneInCorso, scelto, alterna, tutti, nessuno, invia } = useSceltaElenco(() => props.comunicazioni);
const confermaApprovaAperta = ref(false);
const confermaEliminaAperta = ref(false);

// «Approva» tocca solo quelle da approvare: alle altre il pulsante della card toglierebbe l'approvazione.
const daApprovare = computed(() => scelte.value.filter((c) => !c.is_approved).length);

function approvaInBlocco(): void {
    invia(route(generateRoute('comunicazioni.approva-in-blocco')), {}, {
        only: PROPS_DOPO_AZIONE,
        tag: TAG_CACHE_ELENCO,
        allaFine: () => {
            confermaApprovaAperta.value = false;
        },
    });
}

function evidenzaInBlocco(inEvidenza: boolean): void {
    invia(route(generateRoute('comunicazioni.evidenza-in-blocco')), { in_evidenza: inEvidenza }, {
        only: PROPS_DOPO_AZIONE,
        tag: TAG_CACHE_ELENCO,
        ottimista: { prop: 'comunicazioni', cambia: () => ({ is_featured: inEvidenza }) },
    });
}

function eliminaInBlocco(): void {
    invia(route(generateRoute('comunicazioni.elimina-in-blocco')), {}, {
        only: PROPS_DOPO_AZIONE,
        tag: TAG_CACHE_ELENCO,
        svuota: true,
        allaFine: () => {
            confermaEliminaAperta.value = false;
        },
    });
}

// Col portale dei condòmini spento il server le approva e le lascia bozze, senza email (`ComunicazioniInBloccoController::approva`):
// la finestra lo dice prima, con le parole della sua risposta (`PortaleCondomini::COMUNICAZIONE_APPROVATA_IN_BOZZA`), e il titolo
// non promette la pubblicazione (D2 della tappa 16 della 1.13.0-beta.5).
const portaleSpento = computed(() => props.portale?.acceso === false);

const titoloApprova = computed(() => {
    const comunicazioni = daApprovare.value === 1 ? '1 comunicazione' : `${daApprovare.value} comunicazioni`;
    return portaleSpento.value ? `Approvi ${comunicazioni}?` : `Approvi e pubblichi ${comunicazioni}?`;
});
const testoApprova = computed(() => {
    const altre = scelti.value.length - daApprovare.value;
    const frase = portaleSpento.value
        ? daApprovare.value === 1
            ? "Il portale dei condòmini è spento: resta nell'archivio come bozza, nessun condòmino la vede e non parte nessuna email."
            : "Il portale dei condòmini è spento: restano nell'archivio come bozze, nessun condòmino le vede e non parte nessuna email."
        : daApprovare.value === 1
          ? "Esce subito in bacheca e partono le email dell'avviso ai destinatari che lo ricevono, come dalla card."
          : "Escono subito in bacheca e partono le email dell'avviso ai destinatari che lo ricevono, come dalla card.";
    if (altre === 0) return frase;
    return `${frase} ${altre === 1 ? "L'altra scelta resta com'è" : `Le altre ${altre} scelte restano come sono`}: non sono da approvare.`;
});
const titoloElimina = computed(() =>
    scelti.value.length === 1 ? 'Eliminare 1 comunicazione?' : `Eliminare ${scelti.value.length} comunicazioni?`,
);
const testoElimina = computed(() =>
    scelti.value.length === 1
        ? 'Si elimina anche ogni suo allegato. Non si annulla.'
        : 'Si eliminano anche i loro allegati. Non si annulla.',
);

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if (condominioSelezionato.value) {
        void loadCondomini();
    }
    if (flashMessage.value) {
        scrollToTop();
    }
});

watch(flashMessage, (nuovo) => {
    if (nuovo) {
        scrollToTop();
    }
});
</script>

<template>
    <Head :title="trans('comunicazioni.header.list_communications_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
            <h1 class="sr-only">{{ trans('comunicazioni.header.list_communications_title') }}</h1>

            <!-- RIGA 1: Barra A2 stati + Nuova comunicazione + Guida (su mobile azioni sopra, barra scorrevole sotto) -->
            <div class="flex flex-col-reverse gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                <nav
                    v-sfuma-ai-bordi
                    data-nav-stati
                    aria-label="Stato comunicazioni"
                    class="flex w-full items-center gap-0.5 overflow-x-auto rounded-[10px] border border-border bg-card p-1 shadow-2xs sm:inline-flex sm:w-auto sm:flex-wrap sm:gap-1"
                >
                    <button
                        v-for="scheda in schedeStato"
                        :key="scheda.chiave"
                        type="button"
                        :data-stato="scheda.chiave"
                        :aria-pressed="statoAttivo === scheda.chiave ? 'true' : 'false'"
                        class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1.5 rounded-[7px] px-2 text-[13px] whitespace-nowrap transition-colors sm:px-2.5"
                        :class="
                            statoAttivo === scheda.chiave
                                ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-slate-400 dark:hover:text-slate-100'
                        "
                        @mouseenter="statoAttivo !== scheda.chiave && precaricaVista(1, { stato: scheda.chiave })"
                        @focus="statoAttivo !== scheda.chiave && precaricaVista(1, { stato: scheda.chiave })"
                        @click="scegliStato(scheda.chiave)"
                    >
                        <span>{{ scheda.etichetta }}</span>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                statoAttivo === scheda.chiave
                                    ? 'opacity-85'
                                    : scheda.evidenzia
                                      ? 'rounded border border-amber-200 bg-amber-50 px-1.5 text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300'
                                      : 'opacity-70'
                            "
                        >
                            {{ scheda.numero }}
                        </span>
                    </button>
                </nav>

                <div class="flex shrink-0 items-center gap-2 sm:justify-end">
                    <Link
                        v-if="puoCreare"
                        :href="urlCrea"
                        prefetch
                        data-azione="nuova-comunicazione"
                        class="inline-flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:h-[30px] sm:flex-none dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('comunicazioni.actions.new_communication') }}</span>
                    </Link>

                    <button
                        type="button"
                        data-azione="guida"
                        class="inline-flex h-8 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:h-[30px] dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        @click="guidaAperta = true"
                    >
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <!-- RIGA 2: 4 KPI sobri neutri per priorità (cliccabili per filtrare) -->
            <div data-kpi-priorita class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 sm:gap-3">
                <button
                    v-for="kpi in kpiPriorita"
                    :key="kpi.chiave"
                    type="button"
                    :data-kpi="kpi.chiave"
                    :aria-pressed="prioritaAttiva === kpi.chiave ? 'true' : 'false'"
                    class="flex cursor-pointer items-center justify-between rounded-xl border bg-card px-3.5 py-2.5 text-left shadow-2xs transition-all hover:bg-muted/35 sm:px-4 sm:py-3"
                    :class="
                        prioritaAttiva === kpi.chiave
                            ? 'border-foreground ring-1 ring-foreground'
                            : 'border-border'
                    "
                    @mouseenter="precaricaVista(1, { priorita: prioritaAttiva === kpi.chiave ? null : kpi.chiave })"
                    @focus="precaricaVista(1, { priorita: prioritaAttiva === kpi.chiave ? null : kpi.chiave })"
                    @click="alternaPriorita(kpi.chiave)"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                            <span class="size-2 shrink-0 rounded-full" :class="kpi.pallino" aria-hidden="true" />
                            <span class="whitespace-nowrap">{{ kpi.etichetta }}</span>
                        </div>
                        <div class="mt-1 text-xl font-bold tracking-tight text-foreground tabular-nums sm:text-2xl">
                            {{ kpi.numero }}
                        </div>
                    </div>
                    <span
                        v-if="prioritaAttiva === kpi.chiave"
                        class="inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-neutral-950 text-white dark:bg-white dark:text-neutral-950"
                        aria-hidden="true"
                    >
                        <X class="size-3" />
                    </span>
                </button>
            </div>

            <!-- RIGA 3: Barra filtri con v-select (.menu-campo) -->
            <div class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                <!-- La selezione (decisioni 944 e 946): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="comunicazioni.length" @tutti="tutti" @nessuno="nessuno">
                    <AzioniInBloccoComunicazioni
                        :scelte="scelte"
                        :in-corso="azioneInCorso"
                        @approva="confermaApprovaAperta = true"
                        @evidenza="evidenzaInBlocco"
                        @elimina="confermaEliminaAperta = true"
                    />
                </BarraSceltaElenco>
                <div v-else class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <div class="flex w-full items-center gap-2 sm:max-w-[290px] sm:flex-1">
                            <CasellaTuttiElenco :scelti="scelti.length" :righe="comunicazioni.length" @tutti="tutti" @nessuno="nessuno" />
                            <div class="relative min-w-0 flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    v-model="ricerca"
                                    type="search"
                                    data-campo="cerca-comunicazioni"
                                    placeholder="Cerca per oggetto…"
                                    aria-label="Cerca per oggetto"
                                    class="h-8 w-full rounded-md border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                />
                            </div>
                        </div>

                        <div class="w-full sm:w-[230px]">
                            <MenuFiltroSelect
                                :model-value="condominioSelezionato"
                                :options="condomini"
                                :loading="caricamentoCondomini"
                                placeholder="Tutti i condomini"
                                aria-label="Filtra per condominio"
                                testo-vuoto="Nessun condominio trovato"
                                searchable
                                clearable
                                @open="loadCondomini"
                                @update:model-value="cambiaCondominio"
                            />
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                data-azione="solo-private"
                                :aria-pressed="soloPrivate ? 'true' : 'false'"
                                class="inline-flex h-8 shrink-0 cursor-pointer items-center gap-1.5 rounded-md border px-2.5 text-xs transition-colors"
                                :class="
                                    soloPrivate
                                        ? 'border-neutral-950 bg-neutral-950 font-semibold text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                        : 'border-border bg-card font-medium text-foreground hover:bg-muted/60'
                                "
                                @mouseenter="precaricaVista(1, { soloPrivate: !soloPrivate })"
                                @focus="precaricaVista(1, { soloPrivate: !soloPrivate })"
                                @click="alternaSoloPrivate"
                            >
                                <Lock class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Solo private</span>
                            </button>

                            <div class="flex-1 sm:hidden">
                                <MenuFiltroSelect
                                    :model-value="ordineAttivo"
                                    :options="opzioniOrdine"
                                    placeholder="Ordina"
                                    aria-label="Ordina elenco comunicazioni"
                                    :searchable="false"
                                    :clearable="false"
                                    compatto
                                    @update:model-value="(val) => cambiaOrdine(val as ChiaveOrdine | null)"
                                />
                            </div>
                        </div>

                        <button
                            v-if="haFiltriAttivi"
                            type="button"
                            data-azione="azzera-filtri"
                            class="self-end text-xs font-medium text-muted-foreground underline-offset-2 hover:text-foreground hover:underline sm:self-center"
                            @click="azzeraFiltri"
                        >
                            Azzera filtri
                        </button>
                    </div>

                    <div class="hidden w-[185px] sm:block">
                        <MenuFiltroSelect
                            :model-value="ordineAttivo"
                            :options="opzioniOrdine"
                            placeholder="Ordina"
                            aria-label="Ordina elenco comunicazioni"
                            :searchable="false"
                            :clearable="false"
                            compatto
                            @update:model-value="(val) => cambiaOrdine(val as ChiaveOrdine | null)"
                        />
                    </div>
                </div>
            </div>

            <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <!-- RIGA 4: Caricamento su lista vuota, elenco card Proposta B oppure stato vuoto pulito -->
            <ElencoInCaricamento :in-corso="inCaricamento" :visibile="caricamentoVisibile && comunicazioni.length > 0">
                <div v-if="inCaricamento && comunicazioni.length === 0" data-caricamento-elenco class="space-y-3" aria-busy="true">
                    <div
                        v-for="n in 3"
                        :key="n"
                        class="animate-pulse rounded-xl border border-border bg-card shadow-2xs"
                    >
                        <div class="flex items-center gap-4 px-5 py-3.5">
                            <div class="h-11 w-11 shrink-0 rounded-lg bg-muted" />
                            <div class="min-w-0 flex-1 space-y-2">
                                <div class="h-4 w-2/5 rounded bg-muted" />
                                <div class="h-3.5 w-3/4 rounded bg-muted/70" />
                            </div>
                            <div class="hidden items-center gap-1.5 md:flex">
                                <div class="h-6 w-20 rounded-md bg-muted" />
                                <div class="h-6 w-14 rounded-md bg-muted" />
                            </div>
                        </div>
                        <div class="flex items-center justify-between border-t border-border/60 bg-slate-50/70 px-5 py-2.5 dark:bg-zinc-900/50">
                            <div class="h-3.5 w-48 rounded bg-muted/70" />
                            <div class="h-3.5 w-28 rounded bg-muted/70" />
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="comunicazioni.length > 0"
                    class="space-y-3"
                >
                    <CardComunicazioneStudio
                        v-for="comunicazione in comunicazioni"
                        :key="comunicazione.id"
                        :comunicazione="comunicazione"
                        sceglibile
                        :scelto="scelto(comunicazione)"
                        @scegli="alterna"
                        @destinatari="apriDestinatari"
                    />
                </div>

                <div
                    v-else
                    data-stato-vuoto
                    class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs"
                >
                    <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                        <Megaphone class="size-5" aria-hidden="true" />
                    </div>
                    <h2 class="text-sm font-semibold text-foreground">
                        {{ haFiltriAttivi ? 'Nessuna comunicazione corrisponde ai filtri' : 'Nessuna comunicazione in bacheca' }}
                    </h2>
                    <p class="mx-auto mt-1 max-w-2xl text-[13px] text-muted-foreground">
                        {{
                            haFiltriAttivi
                                ? 'Prova a rimuovere uno dei filtri attivi oppure cambia scheda nella barra in alto.'
                                : 'Crea la prima comunicazione per avvisare i condomini, raccogliere prese visione o programmare un’uscita.'
                        }}
                    </p>
                </div>
            </ElencoInCaricamento>

            <!-- RIGA 5: Paginazione con selettore righe per pagina e frecce prima/precedente/successiva/ultima -->
            <BarraPaginazioneElenco
                :meta="meta"
                aria-label="Paginazione comunicazioni"
                @cambia-pagina="(pagina) => applicaFiltri(pagina)"
                @cambia-righe="cambiaRighePerPagina"
                @precarica-pagina="(pagina) => precaricaVista(pagina)"
            />
        </div>
        </div>

        <CassettoDestinatariComunicazione
            :open="cassettoDestinatariAperto"
            :comunicazione="comunicazioneDestinatari"
            @update:open="cassettoDestinatariAperto = $event"
        />

        <ConfirmDialog
            v-model="confermaApprovaAperta"
            :title="titoloApprova"
            :description="testoApprova"
            :confirm-text="`Approva ${daApprovare}`"
            cancel-text="Annulla"
            :loading="azioneInCorso"
            @confirm="approvaInBlocco"
        />

        <ConfirmDialog
            v-model="confermaEliminaAperta"
            :title="titoloElimina"
            :description="testoElimina"
            :confirm-text="`Elimina ${scelti.length}`"
            cancel-text="Annulla"
            variant="destructive"
            :loading="azioneInCorso"
            @confirm="eliminaInBlocco"
        />

        <GuidaDellaBachecaStudio :open="guidaAperta" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
