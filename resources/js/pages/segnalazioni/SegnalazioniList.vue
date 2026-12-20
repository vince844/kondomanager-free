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
import { BookOpen, Lock, Plus, Search, Wrench, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import { useCaricamentoVisibile } from '@/composables/useTabellaServer';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import type { StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import AzioniInBloccoSegnalazioni from '@/components/segnalazioni/AzioniInBloccoSegnalazioni.vue';
import CardSegnalazioneStudio from '@/components/segnalazioni/CardSegnalazioneStudio.vue';
import CassettoPersoneSegnalazione from '@/components/segnalazioni/CassettoPersoneSegnalazione.vue';
import GuidaElencoSegnalazioniStudio from '@/components/segnalazioni/GuidaElencoSegnalazioniStudio.vue';
import { TooltipProvider } from '@/components/ui/tooltip';
import { usePermission } from '@/composables/permissions';
import { useCondomini } from '@/composables/useCondomini';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AssegnatarioFiltro } from '@/lib/segnalazioni/assegnazione';
import type { Flash } from '@/types/flash';
import type { PaginationMeta } from '@/types/pagination';
import type { ConteggiStatoSegnalazioni, PriorityValue, Segnalazione, Stats, StatoValue } from '@/types/segnalazioni';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

type SchedaStato = 'all' | 'aperta' | 'in lavorazione' | 'chiusa' | 'pending' | 'draft';
type ChiaveOrdine = 'recenti' | 'priorita' | 'stato' | 'condominio';

interface OpzioneSelect {
    value: string;
    label: string;
}

interface FiltriServer {
    subject?: string | null;
    priority?: string[] | null;
    stato?: string[] | null;
    condominio_id?: Array<string | number> | null;
    visibility?: string[] | null;
    solo_private?: boolean | number | string | null;
    assegnazione?: string[] | null;
}

const props = withDefaults(
    defineProps<{
        segnalazioni: Segnalazione[];
        stats: Stats;
        conteggi_stato?: ConteggiStatoSegnalazioni;
        meta: PaginationMeta;
        filters?: FiltriServer;
        sort?: string | null;
        direction?: string | null;
        assegnatari?: AssegnatarioFiltro[];
        // Decisione 1555 (1): con il portale dei condòmini spento «Approva» non pubblica, e la finestra lo dice prima.
        portale?: StatoDelPortale | null;
    }>(),
    {
        conteggi_stato: undefined,
        filters: () => ({}),
        sort: null,
        direction: null,
        assegnatari: () => [],
        portale: null,
    },
);

const page = usePage<{ flash?: { message?: Flash }; auth?: { user?: { id?: number } } }>();
const flashMessage = computed(() => page.props.flash?.message);
const utenteCorrenteId = computed(() => page.props.auth?.user?.id ?? null);
const { generateRoute, hasPermission } = usePermission();
const { condomini, isLoading: caricamentoCondomini, loadCondomini } = useCondomini();

const breadcrumbs: never[] = [];
const guidaAperta = ref(false);
const cassettoPersoneAperto = ref(false);
const segnalazionePersone = ref<Segnalazione | null>(null);

function schedaInizialeDaFiltri(): SchedaStato {
    const stati = props.filters?.stato ?? [];
    for (const candidato of ['aperta', 'in lavorazione', 'chiusa'] as const) {
        if (stati.includes(candidato)) {
            return candidato;
        }
    }

    const vis = props.filters?.visibility ?? [];
    for (const candidato of ['pending', 'draft'] as const) {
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
    if (props.sort === 'stato') {
        return 'stato';
    }
    if (props.sort === 'condominio') {
        return 'condominio';
    }

    return 'recenti';
}

const schedaAttiva = ref<SchedaStato>(schedaInizialeDaFiltri());
const prioritaAttiva = ref<PriorityValue | null>(
    (props.filters?.priority?.[0] as PriorityValue | undefined) ?? null,
);
const condominioSelezionato = ref<string | null>(
    props.filters?.condominio_id?.[0] !== undefined ? String(props.filters.condominio_id[0]) : null,
);
const assegnazioneSelezionata = ref<string | null>(
    props.filters?.assegnazione?.[0] !== undefined ? String(props.filters.assegnazione[0]) : null,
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
    { value: 'stato', label: 'Stato lavorazione' },
    { value: 'condominio', label: 'Condominio (A–Z)' },
]);

const opzioniAssegnazione = computed<OpzioneSelect[]>(() => {
    const opzioni: OpzioneSelect[] = [
        { value: 'mie', label: 'Seguite da me' },
        { value: 'nessuno', label: 'Non assegnate' },
    ];

    for (const persona of props.assegnatari ?? []) {
        if (utenteCorrenteId.value !== null && persona.id === utenteCorrenteId.value) {
            continue;
        }
        opzioni.push({
            value: String(persona.id),
            label: persona.name,
        });
    }

    return opzioni;
});

const conteggi = computed<ConteggiStatoSegnalazioni>(() => {
    if (props.conteggi_stato) {
        return props.conteggi_stato;
    }

    const totale = (props.stats?.urgente ?? 0) + (props.stats?.alta ?? 0) + (props.stats?.media ?? 0) + (props.stats?.bassa ?? 0);
    return {
        tutte: totale,
        aperte: 0,
        in_lavorazione: 0,
        chiuse: 0,
        da_approvare: 0,
        bozze: 0,
    };
});

const schedeLavorazione = computed(() => [
    { chiave: 'all' as const, etichetta: 'Tutte', numero: conteggi.value.tutte },
    { chiave: 'aperta' as const, etichetta: 'Aperte', numero: conteggi.value.aperte },
    { chiave: 'in lavorazione' as const, etichetta: 'In lavorazione', numero: conteggi.value.in_lavorazione },
    { chiave: 'chiusa' as const, etichetta: 'Chiuse', numero: conteggi.value.chiuse },
]);

const schedeModerazione = computed(() => [
    {
        chiave: 'pending' as const,
        etichetta: 'Da approvare',
        numero: conteggi.value.da_approvare,
        evidenzia: conteggi.value.da_approvare > 0,
    },
    {
        chiave: 'draft' as const,
        etichetta: 'Bozze',
        numero: conteggi.value.bozze,
        evidenzia: false,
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
        schedaAttiva.value !== 'all' ||
        prioritaAttiva.value !== null ||
        condominioSelezionato.value !== null ||
        assegnazioneSelezionata.value !== null ||
        soloPrivate.value ||
        ricerca.value.trim() !== '',
);

const puoCreare = computed(() => hasPermission([Permission.CREATE_SEGNALAZIONI]));
const urlCrea = computed(() => route(generateRoute('segnalazioni.create')));

interface OverrideParametri {
    scheda?: SchedaStato;
    priorita?: PriorityValue | null;
    soloPrivate?: boolean;
    perPage?: number;
}

const PROPS_ELENCO = ['segnalazioni', 'meta', 'filters', 'sort', 'direction'];
const TAG_CACHE_ELENCO = 'segnalazioni-elenco';

function parametriRichiesta(pagina: number = 1, override: OverrideParametri = {}): Record<string, unknown> {
    const sortMap: Record<ChiaveOrdine, { sort: string; direction: 'asc' | 'desc' }> = {
        recenti: { sort: 'created_at', direction: 'desc' },
        priorita: { sort: 'priority', direction: 'desc' },
        stato: { sort: 'stato', direction: 'desc' },
        condominio: { sort: 'condominio', direction: 'asc' },
    };

    const scheda = override.scheda !== undefined ? override.scheda : schedaAttiva.value;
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
    if (assegnazioneSelezionata.value) {
        params.assegnazione = [assegnazioneSelezionata.value];
    }
    if (scheda === 'aperta' || scheda === 'in lavorazione' || scheda === 'chiusa') {
        params.stato = [scheda];
    } else if (scheda === 'pending' || scheda === 'draft') {
        params.visibility = [scheda];
    }
    if (privateFlag) {
        params.solo_private = 1;
    }

    return params;
}

function precaricaVista(pagina: number = 1, override: OverrideParametri = {}): void {
    router.prefetch?.(
        route(generateRoute('segnalazioni.index')),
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
    router.get(route(generateRoute('segnalazioni.index')), parametriRichiesta(pagina, override) as never, {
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

function scegliScheda(nuova: SchedaStato): void {
    if (schedaAttiva.value === nuova) {
        return;
    }
    schedaAttiva.value = nuova;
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

function cambiaAssegnazione(valore: string | null): void {
    assegnazioneSelezionata.value = valore || null;
    applicaFiltri(1);
}

function cambiaOrdine(valore: ChiaveOrdine | null): void {
    ordineAttivo.value = valore || 'recenti';
    applicaFiltri(1);
}

function azzeraFiltri(): void {
    schedaAttiva.value = 'all';
    prioritaAttiva.value = null;
    condominioSelezionato.value = null;
    assegnazioneSelezionata.value = null;
    soloPrivate.value = false;
    ricerca.value = '';
    applicaFiltri(1);
}

function apriPersone(segnalazione: Segnalazione): void {
    segnalazionePersone.value = segnalazione;
    cassettoPersoneAperto.value = true;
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

// ── Le azioni in blocco (decisioni 941 e 943) ────────────────────────────────────────────────────────────────────────
// La selezione è della pagina: quando l'elenco cambia restano scelte solo le segnalazioni che ci sono ancora, così cambiare
// pagina o filtro la svuota e un'azione che cambia un valore la lascia com'è, per farne un'altra sulle stesse righe.
const scelti = ref<number[]>([]);

watch(
    () => props.segnalazioni,
    (righe) => {
        const presenti = new Set(righe.map((s) => Number(s.id)));
        scelti.value = scelti.value.filter((id) => presenti.has(id));
    },
);

function alternaScelta(segnalazione: Segnalazione): void {
    const id = Number(segnalazione.id);
    scelti.value = scelti.value.includes(id) ? scelti.value.filter((x) => x !== id) : [...scelti.value, id];
}

const scelte = computed(() => props.segnalazioni.filter((s) => scelti.value.includes(Number(s.id))));

// Come le azioni della card: tornano l'elenco, i numeri e il messaggio, e la cache dei precaricamenti si butta.
const PROPS_DOPO_AZIONE = ['segnalazioni', 'meta', 'stats', 'conteggi_stato', 'flash', 'inbox_count'];
const azioneInCorso = ref(false);
const confermaEliminaAperta = ref(false);

/**
 * Una richiesta in blocco. Con `cambia` la card cambia subito (`optimistic` di Inertia): se il server rifiuta tutta la
 * richiesta torna com'era, se ne fa solo una parte l'elenco che risponde dice com'è davvero.
 */
function inBlocco(rotta: string, dati: Record<string, unknown>, cambia?: (s: Segnalazione) => Partial<Segnalazione>): void {
    if (scelti.value.length === 0 || azioneInCorso.value) return;
    const ids = [...scelti.value];
    azioneInCorso.value = true;
    router.post(route(generateRoute(rotta)), { ids, ...dati }, {
        only: PROPS_DOPO_AZIONE,
        preserveState: true,
        preserveScroll: true,
        showProgress: false,
        invalidateCacheTags: [TAG_CACHE_ELENCO],
        ...(cambia
            ? {
                  optimistic: (pagina: Record<string, unknown>) => ({
                      segnalazioni: (pagina.segnalazioni as Segnalazione[]).map((s) => (ids.includes(Number(s.id)) ? { ...s, ...cambia(s) } : s)),
                  }),
              }
            : {}),
        onFinish: () => {
            azioneInCorso.value = false;
        },
    });
}

function statoInBlocco(valore: StatoValue): void {
    inBlocco('segnalazioni.stato-in-blocco', { valore }, () => ({ stato: valore }));
}

function prioritaInBlocco(valore: PriorityValue): void {
    inBlocco('segnalazioni.priorita-in-blocco', { valore }, () => ({ priority: valore }));
}

// L'assegnazione aspetta il server: chi la riceve può non essere più assegnabile, e con l'impostazione dello studio porta
// le aperte «In lavorazione».
function assegnaInBlocco(userId: number | null): void {
    inBlocco('segnalazioni.assegna-in-blocco', { assigned_to: userId });
}

// «Approva» col portale dei condòmini spento (decisione 1555 (1)): l'approvazione vale, ma la segnalazione resta non pubblicata e
// non parte nessuna email. La finestra lo dice prima, e solo allora: col portale acceso «Approva» va subito, come prima.
const portaleSpento = computed(() => props.portale?.acceso === false);
const confermaApprovaAperta = ref(false);
const quanteDaApprovare = computed(() => scelte.value.filter((s) => !s.is_approved).length);

const titoloApprova = computed(() =>
    quanteDaApprovare.value === 1 ? 'Approvi 1 segnalazione?' : `Approvi ${quanteDaApprovare.value} segnalazioni?`,
);
const testoApprova = computed(() => {
    const frase =
        quanteDaApprovare.value === 1
            ? "Il portale dei condòmini è spento: resta non pubblicata, nel portale la vede solo chi l'ha scritta e non parte nessuna email."
            : "Il portale dei condòmini è spento: restano non pubblicate, nel portale ognuna la vede solo chi l'ha scritta e non parte nessuna email.";
    const gia = scelte.value.length - quanteDaApprovare.value;
    if (gia === 0) return frase;

    return gia === 1
        ? `${frase} L'altra scelta resta com'è: è già approvata.`
        : `${frase} Le altre ${gia} scelte restano come sono: sono già approvate.`;
});

function clicApprovaInBlocco(): void {
    if (portaleSpento.value) {
        confermaApprovaAperta.value = true;
        return;
    }

    approvaInBlocco();
}

function approvaInBlocco(): void {
    confermaApprovaAperta.value = false;
    const pubblicata = !portaleSpento.value;
    inBlocco('segnalazioni.approva-in-blocco', {}, () => ({ is_approved: true, is_published: pubblicata }));
}

function evidenzaInBlocco(inEvidenza: boolean): void {
    inBlocco('segnalazioni.evidenza-in-blocco', { in_evidenza: inEvidenza }, () => ({ is_featured: inEvidenza }));
}

function eliminaInBlocco(): void {
    if (scelti.value.length === 0) return;
    azioneInCorso.value = true;
    router.post(route(generateRoute('segnalazioni.elimina-in-blocco')), { ids: scelti.value }, {
        only: PROPS_DOPO_AZIONE,
        preserveState: true,
        preserveScroll: true,
        showProgress: false,
        invalidateCacheTags: [TAG_CACHE_ELENCO],
        onSuccess: () => {
            scelti.value = [];
        },
        onFinish: () => {
            azioneInCorso.value = false;
            confermaEliminaAperta.value = false;
        },
    });
}

const titoloElimina = computed(() =>
    scelti.value.length === 1 ? 'Eliminare 1 segnalazione?' : `Eliminare ${scelti.value.length} segnalazioni?`,
);
const testoElimina = computed(() =>
    scelti.value.length === 1
        ? "Si elimina anche ogni suo allegato, ed esce da «Da fare». Non si annulla."
        : "Si eliminano anche i loro allegati, ed escono da «Da fare». Non si annulla.",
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
    <Head :title="trans('segnalazioni.header.list_tickets_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <TooltipProvider :delay-duration="150">
            <div class="min-h-full">
                <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                    <h1 class="sr-only">{{ trans('segnalazioni.header.list_tickets_title') }}</h1>

                    <!-- RIGA 1: Barra A2 (lavorazione + moderazione/bozze) + Nuova segnalazione + Guida -->
                    <div class="flex flex-col-reverse gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <nav
                            v-sfuma-ai-bordi
                            data-nav-stati
                            aria-label="Stato segnalazioni"
                            class="flex w-full items-center gap-0.5 overflow-x-auto rounded-[10px] border border-border bg-card p-1 shadow-2xs sm:inline-flex sm:w-auto sm:flex-wrap sm:gap-1"
                        >
                            <button
                                v-for="scheda in schedeLavorazione"
                                :key="scheda.chiave"
                                type="button"
                                :data-stato="scheda.chiave"
                                :aria-pressed="schedaAttiva === scheda.chiave ? 'true' : 'false'"
                                class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1.5 rounded-[7px] px-2 text-[13px] whitespace-nowrap transition-colors sm:px-2.5"
                                :class="
                                    schedaAttiva === scheda.chiave
                                        ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                        : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-slate-400 dark:hover:text-slate-100'
                                "
                                @mouseenter="schedaAttiva !== scheda.chiave && precaricaVista(1, { scheda: scheda.chiave })"
                                @focus="schedaAttiva !== scheda.chiave && precaricaVista(1, { scheda: scheda.chiave })"
                                @click="scegliScheda(scheda.chiave)"
                            >
                                <span>{{ scheda.etichetta }}</span>
                                <span
                                    class="text-xs tabular-nums"
                                    :class="schedaAttiva === scheda.chiave ? 'opacity-85' : 'opacity-70'"
                                >
                                    {{ scheda.numero }}
                                </span>
                            </button>

                            <span class="mx-0.5 h-4 w-px shrink-0 bg-border" aria-hidden="true" />

                            <button
                                v-for="scheda in schedeModerazione"
                                :key="scheda.chiave"
                                type="button"
                                :data-stato="scheda.chiave"
                                :aria-pressed="schedaAttiva === scheda.chiave ? 'true' : 'false'"
                                class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1.5 rounded-[7px] px-2 text-[13px] whitespace-nowrap transition-colors sm:px-2.5"
                                :class="
                                    schedaAttiva === scheda.chiave
                                        ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                        : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-slate-400 dark:hover:text-slate-100'
                                "
                                @mouseenter="schedaAttiva !== scheda.chiave && precaricaVista(1, { scheda: scheda.chiave })"
                                @focus="schedaAttiva !== scheda.chiave && precaricaVista(1, { scheda: scheda.chiave })"
                                @click="scegliScheda(scheda.chiave)"
                            >
                                <span>{{ scheda.etichetta }}</span>
                                <span
                                    class="text-xs tabular-nums"
                                    :class="
                                        schedaAttiva === scheda.chiave
                                            ? 'opacity-85'
                                            : scheda.evidenzia
                                              ? 'rounded border border-amber-200 bg-amber-50 px-1.5 font-semibold text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300'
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
                                data-azione="nuova-segnalazione"
                                class="inline-flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:h-[30px] sm:flex-none dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            >
                                <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ trans('segnalazioni.actions.new_ticket') }}</span>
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

                    <!-- RIGA 3: Barra filtri con vue-select (.menu-campo.filtro-select) -->
                    <div class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                        <!-- La selezione (decisione 944): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                        <BarraSceltaElenco
                            v-if="scelti.length > 0"
                            :scelti="scelti.length"
                            :righe="segnalazioni.length"
                            @tutti="scelti = segnalazioni.map((s) => Number(s.id))"
                            @nessuno="scelti = []"
                        >
                            <AzioniInBloccoSegnalazioni
                                :scelte="scelte"
                                :assegnatari="assegnatari"
                                :in-corso="azioneInCorso"
                                @stato="statoInBlocco"
                                @priorita="prioritaInBlocco"
                                @assegna="assegnaInBlocco"
                                @approva="clicApprovaInBlocco"
                                @evidenza="evidenzaInBlocco"
                                @elimina="confermaEliminaAperta = true"
                            />
                        </BarraSceltaElenco>
                        <div v-else class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                            <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                                <div class="flex w-full items-center gap-2 sm:w-[265px] sm:max-w-[295px] sm:flex-1">
                                    <CasellaTuttiElenco
                                        :scelti="scelti.length"
                                        :righe="segnalazioni.length"
                                        @tutti="scelti = segnalazioni.map((s) => Number(s.id))"
                                        @nessuno="scelti = []"
                                    />
                                    <div class="relative min-w-0 flex-1">
                                        <Search
                                            class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                        <input
                                            v-model="ricerca"
                                            type="search"
                                            data-campo="cerca-segnalazioni"
                                            placeholder="Cerca per oggetto…"
                                            aria-label="Cerca per oggetto"
                                            class="h-8 w-full rounded-md border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        />
                                    </div>
                                </div>

                                <div class="w-full sm:w-[215px]">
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

                                <div class="w-full sm:w-[185px]">
                                    <MenuFiltroSelect
                                        :model-value="assegnazioneSelezionata"
                                        :options="opzioniAssegnazione"
                                        placeholder="Seguita da: tutti"
                                        aria-label="Filtra per chi la segue"
                                        testo-vuoto="Nessun operatore trovato"
                                        searchable
                                        clearable
                                        @update:model-value="cambiaAssegnazione"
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
                                            aria-label="Ordina elenco segnalazioni"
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
                                    aria-label="Ordina elenco segnalazioni"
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
                    <ElencoInCaricamento :in-corso="inCaricamento" :visibile="caricamentoVisibile && segnalazioni.length > 0">
                        <div v-if="inCaricamento && segnalazioni.length === 0" data-caricamento-elenco class="space-y-3" aria-busy="true">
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
                            v-else-if="segnalazioni.length > 0"
                            class="space-y-3"
                        >
                            <CardSegnalazioneStudio
                                v-for="segnalazione in segnalazioni"
                                :key="segnalazione.id"
                                :segnalazione="segnalazione"
                                sceglibile
                                :scelto="scelti.includes(Number(segnalazione.id))"
                                :portale="portale"
                                @scegli="alternaScelta"
                                @persone="apriPersone"
                            />
                        </div>

                        <div
                            v-else
                            data-stato-vuoto
                            class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs"
                        >
                            <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                                <Wrench class="size-5" aria-hidden="true" />
                            </div>
                            <h2 class="text-sm font-semibold text-foreground">
                                {{ haFiltriAttivi ? 'Nessuna segnalazione corrisponde ai filtri' : 'Nessuna segnalazione presente' }}
                            </h2>
                            <p class="mx-auto mt-1 max-w-2xl text-[13px] text-muted-foreground">
                                {{
                                    haFiltriAttivi
                                        ? 'Prova a rimuovere uno dei filtri attivi oppure cambia scheda nella barra in alto.'
                                        : 'Quando un condòmino invia una segnalazione dal portale o lo studio ne apre una nuova, comparirà in questo elenco.'
                                }}
                            </p>
                        </div>
                    </ElencoInCaricamento>

                    <!-- RIGA 5: Paginazione con selettore righe per pagina e frecce prima/precedente/successiva/ultima -->
                    <BarraPaginazioneElenco
                        :meta="meta"
                        aria-label="Paginazione segnalazioni"
                        @cambia-pagina="(pagina) => applicaFiltri(pagina)"
                        @cambia-righe="cambiaRighePerPagina"
                        @precarica-pagina="(pagina) => precaricaVista(pagina)"
                    />
                </div>
            </div>

            <CassettoPersoneSegnalazione
                :open="cassettoPersoneAperto"
                :segnalazione="segnalazionePersone"
                @update:open="cassettoPersoneAperto = $event"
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

            <ConfirmDialog
                v-model="confermaApprovaAperta"
                :title="titoloApprova"
                :description="testoApprova"
                :confirm-text="`Approva ${quanteDaApprovare}`"
                cancel-text="Annulla"
                :loading="azioneInCorso"
                @confirm="approvaInBlocco"
            />

            <GuidaElencoSegnalazioniStudio :open="guidaAperta" @update:open="guidaAperta = $event" />
        </TooltipProvider>
    </AppLayout>
</template>
