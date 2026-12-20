<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'agenda dello studio a card (decisione 935), sul modello dell'archivio dei documenti.
 *
 * - **Le linguette** (decisione 971), come nei documenti: «Prossimi 60 giorni», «Entro 7 giorni», «Entro 30 giorni» e, dopo
 *   una riga, «Scaduti negli ultimi 7 giorni», in giallo se ce ne sono (parametro `card`, una alla volta: erano le quattro
 *   card della decisione 935). Le conta il server sulle stesse righe dell'elenco (`App\Services\Eventi\AgendaDelloStudio`).
 * - **Le card:** le tre categorie con più eventi nei prossimi 60 giorni; un clic sceglie quella categoria da sola nel menu
 *   «Tutte le categorie», un secondo clic la toglie, come nei documenti. Valgono insieme alla linguetta. Sono sempre tre
 *   (decisione 1451): se meno di tre categorie hanno eventi, le altre card sono le categorie che seguono, con «0» e senza clic.
 * - **La barra:** ricerca per titolo, il periodo («Qualsiasi data», le scelte veloci o le date dal calendario), «Tutte le
 *   categorie», il conteggio. L'ordine è sempre per data, dal più vicino.
 * - **L'elenco per giorno:** il titolo del giorno e quanto manca, poi una `CardEventoStudio` per evento. Le scadenze di una
 *   stessa rata arrivano già raggruppate dal server.
 * - **«Elenco | Calendario»** (Coda 1055): l'altra vista è `EventiCalendario`; il programma ricorda l'ultima scelta. Accanto,
 *   «Categorie» (Coda 936) apre `CategorieEventi`.
 * - **Modifica ed elimina:** un evento che si ripete chiede prima quale data (`FinestraSerieEvento`), come prima.
 * - **Più eventi insieme** (decisione 946): la casella c'è solo sugli eventi singoli; con qualcosa di scelto la riga dei
 *   filtri diventa la barra con «Approva» ed «Elimina». Le serie, le sedute delle assemblee e le scadenze delle rate si
 *   cambiano dalla loro card.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Calendar, CalendarDays, Check, ChevronDown, ChevronLeft, Plus, Search, Tags, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import LinguetteStatoElenco, { type Linguetta } from '@/components/LinguetteStatoElenco.vue';
import SceltaSegmentata from '@/components/SceltaSegmentata.vue';
import AzioniInBloccoEventi from '@/components/eventi/AzioniInBloccoEventi.vue';
import CardEventoStudio from '@/components/eventi/CardEventoStudio.vue';
import CassettoPersoneRata from '@/components/eventi/CassettoPersoneRata.vue';
import FiltroCategorieEvento from '@/components/eventi/FiltroCategorieEvento.vue';
import FinestraSerieEvento from '@/components/eventi/FinestraSerieEvento.vue';
import GuidaAgendaStudio from '@/components/eventi/GuidaAgendaStudio.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CardNumeriElenco, { type CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { RangeCalendar } from '@/components/ui/range-calendar';
import { usePermission } from '@/composables/permissions';
import { confermaEliminaInBlocco, useAzioniEvento } from '@/composables/useAzioniEvento';
import { useSceltaElenco } from '@/composables/useSceltaElenco';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { quantoManca, titoloDelGiorno, urgenza } from '@/lib/eventi/agenda';
import { VISTE_AGENDA } from '@/lib/eventi/visteAgenda';
import { giornoDelCalendario, oggiLocale } from '@/lib/giorno';
import type { BreadcrumbItem } from '@/types';
import type { RigaAgendaStudio } from '@/types/eventi';
import type { Flash } from '@/types/flash';

type ChiaveCard = 'tutti' | 'scaduti' | 'sette' | 'trenta';
type Elenco = Array<string | number> | string | number | null | undefined;

interface FiltriServer {
    card?: string | null;
    search?: string | null;
    title?: string | null;
    category_id?: Elenco;
    date_from?: string | null;
    date_to?: string | null;
}

const props = withDefaults(
    defineProps<{
        eventi: RigaAgendaStudio[];
        meta: MetaPaginazioneElenco;
        filters?: FiltriServer;
        categorie?: Array<{ id: number; name: string }>;
        conteggi_card?: Partial<Record<ChiaveCard, number>> | null;
        conteggi_categorie?: Record<string, number> | null;
    }>(),
    {
        filters: () => ({}),
        categorie: () => [],
        conteggi_card: null,
        conteggi_categorie: null,
    },
);

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { hasPermission, generateRoute } = usePermission();
const puoCreare = computed(() => hasPermission([Permission.CREATE_EVENTS]));

// Filtri e pagine chiedono al server solo l'elenco e i suoi numeri: il resto della pagina non cambia (12/12/2026).
const SOLO_ELENCO = ['eventi', 'meta', 'filters', 'conteggi_card', 'conteggi_categorie'];
const { inCorso, caricamentoVisibile, filtra, suPaginazione, filtroMostrato, precaricaFiltro } = useTabellaServer(
    () => route(generateRoute('eventi.index')),
    { only: SOLO_ELENCO },
);

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

/**
 * «Calendario» (Coda 1055): la ricerca e le categorie restano; le linguette e il periodo sono dell'elenco. La pagina si apre al clic (visita istantanea
 * di Inertia), sul mese di oggi, e gli eventi arrivano subito dopo.
 */
function apriIlCalendario(): void {
    const filtri = {
        ...(ricerca.value.trim() ? { search: ricerca.value.trim() } : {}),
        ...(categorieScelte.value.length > 0 ? { category_id: categorieScelte.value } : {}),
    };
    router.get(route(generateRoute('eventi.index')), { vista: 'calendario', ...filtri }, {
        replace: true,
        component: 'eventi/EventiCalendario',
        pageProps: (_attuali: Record<string, unknown>, condivise: Record<string, unknown>) => ({
            ...condivise,
            flash: {},
            eventi: [],
            periodo: null,
            modo: 'mese',
            giorno: oggi,
            categorie: props.categorie,
            filters: filtri,
        }),
    });
}

/** Il calendario è un pezzo di programma a parte: si scarica appena il mouse arriva sulla scelta. */
function preparaIlCalendario(evento: PointerEvent): void {
    if (evento.pointerType !== 'mouse') return;
    void import('@/pages/eventi/EventiCalendario.vue');
    void import('@/components/eventi/GrigliaCalendarioAgenda.vue');
}

const oggi = oggiLocale();

function comeElenco(grezzo: Elenco): string[] {
    if (Array.isArray(grezzo)) return grezzo.map((v) => String(v)).filter(Boolean);
    if (grezzo !== null && grezzo !== undefined && String(grezzo) !== '') return [String(grezzo)];
    return [];
}

// ── Le linguette (decisione 971): erano le 4 card della decisione 935 ──────────────────────────────────────────────
// Il parametro resta `card`, come lo legge il server. «Scaduti» sta dopo una riga: è il passato, le altre tre il futuro.
const cardAttiva = computed<ChiaveCard>(() => {
    // La linguetta si accende al clic, prima che il server risponda.
    const c = filtroMostrato('card', props.filters?.card ?? null);
    return c === 'scaduti' || c === 'sette' || c === 'trenta' ? c : 'tutti';
});

const linguette = computed<Linguetta[]>(() => {
    const n = (chiave: ChiaveCard) => Number(props.conteggi_card?.[chiave] ?? 0);
    return [
        { chiave: 'tutti', etichetta: 'Prossimi 60 giorni', corta: '60 giorni', numero: n('tutti') },
        { chiave: 'sette', etichetta: 'Entro 7 giorni', corta: '7 giorni', numero: n('sette') },
        { chiave: 'trenta', etichetta: 'Entro 30 giorni', corta: '30 giorni', numero: n('trenta') },
        { chiave: 'scaduti', etichetta: 'Scaduti negli ultimi 7 giorni', corta: 'Scaduti', numero: n('scaduti'), evidenzia: n('scaduti') > 0, separata: true },
    ];
});

function scegliLinguetta(chiave: string): void {
    if (chiave === cardAttiva.value) return;
    filtra({ card: chiave === 'tutti' ? null : chiave });
}

/** Passando sopra una linguetta la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaLinguetta(chiave: string): void {
    if (chiave === cardAttiva.value) return;
    precaricaFiltro({ card: chiave === 'tutti' ? null : chiave });
}

// ── Ricerca per titolo ───────────────────────────────────────────────────────────────────────────────────────────
// `title` è il nome di prima: un indirizzo salvato con `?title=` apre la pagina con la casella già piena.
const ricercaIniziale = (props.filters?.search ?? props.filters?.title ?? '') || '';
const ricerca = ref(typeof ricercaIniziale === 'string' ? ricercaIniziale : '');
const ultimaRicercaInviata = ref(ricerca.value.trim());

watchDebounced(
    ricerca,
    (nuovo) => {
        const pulito = nuovo.trim();
        if (pulito === ultimaRicercaInviata.value) return;
        ultimaRicercaInviata.value = pulito;
        filtra({ search: pulito || null, title: null });
    },
    { debounce: 300 },
);

function azzeraRicerca(): void {
    ricerca.value = '';
    if (ultimaRicercaInviata.value !== '') {
        ultimaRicercaInviata.value = '';
        filtra({ search: null, title: null });
    }
}

// ── Il periodo ───────────────────────────────────────────────────────────────────────────────────────────────────
const MESI = ['Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno', 'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'];

function piuGiorni(giorno: string, n: number): string {
    const [a, m, g] = giorno.split('-').map(Number);
    return oggiLocale(new Date(a, m - 1, g + n));
}

function mese(scarto: number): { da: string; a: string; etichetta: string } {
    const [a, m] = oggi.split('-').map(Number);
    const primo = new Date(a, m - 1 + scarto, 1);
    const ultimo = new Date(primo.getFullYear(), primo.getMonth() + 1, 0);
    const anno = primo.getFullYear() !== a ? ` ${primo.getFullYear()}` : '';
    return { da: oggiLocale(primo), a: oggiLocale(ultimo), etichetta: `${MESI[primo.getMonth()]}${anno}` };
}

const periodiVeloci = computed(() => [
    { chiave: 'sette', etichetta: 'I prossimi 7 giorni', da: oggi, a: piuGiorni(oggi, 7) },
    { chiave: 'trenta', etichetta: 'I prossimi 30 giorni', da: oggi, a: piuGiorni(oggi, 30) },
    { chiave: 'questo-mese', ...mese(0) },
    { chiave: 'mese-dopo', ...mese(1) },
]);

const periodo = computed(() => {
    const da = props.filters?.date_from ? String(props.filters.date_from).slice(0, 10) : null;
    const a = props.filters?.date_to ? String(props.filters.date_to).slice(0, 10) : null;
    return da || a ? { da, a } : null;
});

const breve = (giorno: string | null) => (giorno ? giorno.split('-').reverse().join('/') : '…');

const etichettaPeriodo = computed(() => {
    if (!periodo.value) return null;
    const veloce = periodiVeloci.value.find((p) => p.da === periodo.value?.da && p.a === periodo.value?.a);
    if (veloce) return veloce.etichetta;
    return `${breve(periodo.value.da)} – ${breve(periodo.value.a)}`;
});

const filtroPeriodoAperto = ref(false);
const sceltaDate = ref(false);
const intervallo = ref<any>({ start: undefined, end: undefined });

watch(filtroPeriodoAperto, (aperto) => {
    if (aperto) {
        sceltaDate.value = false;
        intervallo.value = { start: undefined, end: undefined };
    }
});

function scegliPeriodo(da: string | null, a: string | null): void {
    filtroPeriodoAperto.value = false;
    if (periodo.value?.da === da && periodo.value?.a === a) {
        filtra({ date_from: null, date_to: null });
        return;
    }
    filtra({ date_from: da, date_to: a });
}

watch(
    intervallo,
    (scelto) => {
        const da = giornoDelCalendario(scelto?.start);
        const a = giornoDelCalendario(scelto?.end);
        if (da && a) {
            filtroPeriodoAperto.value = false;
            filtra({ date_from: da, date_to: a });
        }
    },
    { deep: true },
);

function togliPeriodo(): void {
    filtra({ date_from: null, date_to: null });
}

// ── «Tutte le categorie» ─────────────────────────────────────────────────────────────────────────────────────────
const categorieScelte = ref<string[]>(comeElenco(props.filters?.category_id));

function eventiNellaCategoria(id: number | string): number {
    return Number(props.conteggi_categorie?.[String(id)] ?? 0);
}

function nomeCategoria(id: string): string {
    return props.categorie.find((c) => String(c.id) === id)?.name ?? `Categoria #${id}`;
}

function alternaCategoria(id: string): void {
    const prossime = categorieScelte.value.includes(id)
        ? categorieScelte.value.filter((v) => v !== id)
        : [...categorieScelte.value, id];
    categorieScelte.value = prossime;
    filtra({ category_id: prossime.length > 0 ? prossime : null });
}

function pulisciCategorie(): void {
    if (categorieScelte.value.length === 0) return;
    categorieScelte.value = [];
    filtra({ category_id: null });
}

// ── Le card: le tre categorie con più eventi nei prossimi 60 giorni (decisione 971) ────────────────────────────────────
// Come nei documenti: un clic sceglie la categoria da sola nel menu, un secondo clic la toglie; a pari numero per nome.
// Sempre tre (decisione 1451): dopo quelle con eventi, fino a tre, le categorie senza eventi nell'ordine in cui le manda il server, con «0» e
// senza clic (filtrerebbero un elenco vuoto); una scelta dal menu resta cliccabile, per toglierla. Con meno di tre categorie, quante sono.
const cardCategorie = computed<CardNumero[]>(() => {
    const tutte = props.categorie.map((c) => ({ id: String(c.id), nome: c.name, numero: eventiNellaCategoria(c.id) }));
    const conEventi = tutte.filter((c) => c.numero > 0).sort((a, b) => b.numero - a.numero || a.nome.localeCompare(b.nome, 'it'));

    return [...conEventi, ...tutte.filter((c) => c.numero === 0)].slice(0, 3).map((c) => {
        const attiva = categorieScelte.value.length === 1 && categorieScelte.value[0] === c.id;

        return { chiave: c.id, etichetta: c.nome, numero: c.numero, icona: Tags, attiva, senzaClic: c.numero === 0 && !attiva };
    });
});

function scegliCardCategoria(id: string): void {
    if (categorieScelte.value.length === 1 && categorieScelte.value[0] === id) {
        pulisciCategorie();
        return;
    }
    categorieScelte.value = [id];
    filtra({ category_id: [id] });
}

/** Passando sopra una card (o toccandola) si prepara la stessa richiesta che farà il clic. */
function preparaCardCategoria(id: string): void {
    if (categorieScelte.value.length === 1 && categorieScelte.value[0] === id) {
        precaricaFiltro({ category_id: null });
        return;
    }
    precaricaFiltro({ category_id: [id] });
}

// ── Azzera tutto, conteggio, paginazione ─────────────────────────────────────────────────────────────────────────
const haChip = computed(() => categorieScelte.value.length > 0 || periodo.value !== null);

const haFiltriAttivi = computed(() => haChip.value || ricerca.value.trim() !== '' || cardAttiva.value !== 'tutti');

function azzeraTuttiIFiltri(): void {
    ricerca.value = '';
    ultimaRicercaInviata.value = '';
    categorieScelte.value = [];
    filtra({ search: null, title: null, category_id: null, date_from: null, date_to: null, card: null });
}

function cambiaPagina(pagina: number): void {
    suPaginazione(pagina, props.meta.per_page, props.meta.per_page);
}

function cambiaRighe(righe: number): void {
    suPaginazione(1, righe, props.meta.per_page);
}

const etichettaConteggio = computed(() => {
    const totale = props.meta?.total ?? props.eventi.length;
    return totale === 1 ? '1 evento' : `${totale} eventi`;
});

// ── L'elenco per giorno ──────────────────────────────────────────────────────────────────────────────────────────
const giorni = computed(() => {
    const ordine: string[] = [];
    const perGiorno = new Map<string, RigaAgendaStudio[]>();
    for (const evento of props.eventi) {
        if (!perGiorno.has(evento.giorno)) {
            perGiorno.set(evento.giorno, []);
            ordine.push(evento.giorno);
        }
        perGiorno.get(evento.giorno)?.push(evento);
    }
    return ordine.map((giorno) => ({
        giorno,
        titolo: titoloDelGiorno(giorno, oggi),
        manca: quantoManca(giorno, oggi),
        urgenza: urgenza(giorno, oggi),
        eventi: perGiorno.get(giorno) ?? [],
    }));
});

const chiave = (evento: RigaAgendaStudio) => `${evento.id}-${evento.giorno}-${evento.ora}`;

// ── Modifica, approvazione, eliminazione ─────────────────────────────────────────────────────────────────────────
// ⚠️ Il ricaricamento chiede anche `flash`: senza, l'esito dell'approvazione non compariva.
const RICARICO = ['eventi', 'meta', 'conteggi_card', 'conteggi_categorie', 'flash'];

const TAG_CACHE_ELENCO = 'eventi-elenco';

const {
    serie, serieAperta, modifica, alternaApprovazione, eliminazione, elimina, titoloEliminazione, testoEliminazione, pulsanteEliminazione,
    varianteEliminazione, confermaEliminazione, confermaSerie, cassettoPersoneAperto, rataDelCassetto, apriPersone,
} = useAzioniEvento(RICARICO, TAG_CACHE_ELENCO);

// ── Le azioni in blocco (decisione 946) ──────────────────────────────────────────────────────────────────────────────
// Si sceglie solo un evento singolo che chi guarda può approvare o eliminare: non le scadenze delle rate (raggruppate o no),
// non le serie (chiedono quale data), non le sedute delle assemblee (si cambiano dall'assemblea).
const sceglibile = (e: RigaAgendaStudio) =>
    !e.gruppo && !e.recurrence_id && e.meta?.type !== 'scadenza_rata_condomino' && (e.puo.approvare || e.puo.eliminare);
const { scelti, scelte, sceglibili, inCorso: azioneInCorso, scelto, alterna, tutti, nessuno, invia } = useSceltaElenco(
    () => props.eventi,
    sceglibile,
);
const confermaEliminaAperta = ref(false);

function approvaInBlocco(): void {
    invia(route(generateRoute('eventi.approva-in-blocco')), {}, {
        only: RICARICO,
        tag: TAG_CACHE_ELENCO,
        ottimista: { prop: 'eventi', cambia: (e) => (e.puo.approvare ? { is_approved: true } : {}) },
    });
}

function eliminaInBlocco(): void {
    invia(route(generateRoute('eventi.elimina-in-blocco')), {}, {
        // Un compito rimandato perde solo il rinvio e torna nell'Action inbox (Coda 1027): il numero nella barra cambia.
        only: [...RICARICO, 'inbox_count'],
        tag: TAG_CACHE_ELENCO,
        svuota: true,
        allaFine: () => {
            confermaEliminaAperta.value = false;
        },
    });
}

// Per i compiti rimandati con «Ricordamelo» la finestra dice che si toglie solo il rinvio (Coda 1027).
const confermaInBlocco = computed(() => confermaEliminaInBlocco(scelte.value));

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if (flashMessage.value) scrollToTop();
});

watch(flashMessage, (nuovo) => {
    if (nuovo) scrollToTop();
});
</script>

<template>
    <Head :title="trans('eventi.header.list_events_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">Agenda</h1>

                <!-- RIGA 1: le linguette; a destra Nuovo evento e la Guida (ultima). Finché accanto ai pulsanti le quattro linguette
                     non stanno su una riga (telefono, tablet, finestra stretta), le azioni vanno sopra e le linguette sotto -->
                <div class="flex flex-col-reverse gap-2.5 xl:flex-row xl:items-center xl:justify-between">
                    <LinguetteStatoElenco
                        :linguette="linguette"
                        :attiva="cardAttiva"
                        aria-label="Quando"
                        class="sm:self-start xl:self-auto"
                        @scegli="scegliLinguetta"
                        @prepara="preparaLinguetta"
                    />

                    <div class="sm:min-h-[38px] flex shrink-0 items-center gap-1.5 sm:justify-end sm:gap-2">
                        <SceltaSegmentata
                            :voci="VISTE_AGENDA"
                            attiva="elenco"
                            aria-label="Come vedere l’agenda"
                            icone-al-telefono
                            @pointerenter="preparaIlCalendario"
                            @scegli="apriIlCalendario"
                        />
                        <Link
                            v-if="puoCreare"
                            :href="route(generateRoute('eventi.create'))"
                            data-azione="nuovo-evento"
                            class="inline-flex h-[30px] flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:flex-none sm:px-3 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        >
                            <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Nuovo evento</span>
                        </Link>
                        <Link
                            :href="route(generateRoute('eventi.categorie.index'))"
                            data-azione="categorie"
                            aria-label="Categorie"
                            class="inline-flex h-[30px] shrink-0 items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 sm:px-2.5 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                        >
                            <Tags class="size-3.5 shrink-0" aria-hidden="true" />
                            <span class="hidden sm:inline">Categorie</span>
                        </Link>
                        <button
                            type="button"
                            data-azione="guida"
                            class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            @click="guidaAperta = true"
                        >
                            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Guida</span>
                        </button>
                    </div>
                </div>

                <!-- RIGA 2: le card, le tre categorie con più eventi nei prossimi 60 giorni -->
                <CardNumeriElenco
                    v-if="cardCategorie.length > 0"
                    :card="cardCategorie"
                    nome="agenda"
                    aria-label="Le categorie con più eventi"
                    @scegli="scegliCardCategoria"
                    @prepara="preparaCardCategoria"
                />

                <!-- RIGA 3: ricerca, periodo, categorie, conteggio -->
                <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                    <!-- La selezione (decisioni 944 e 946): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                    <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="sceglibili.length" @tutti="tutti" @nessuno="nessuno">
                        <AzioniInBloccoEventi
                            :scelte="scelte"
                            :in-corso="azioneInCorso"
                            @approva="approvaInBlocco"
                            @elimina="confermaEliminaAperta = true"
                        />
                    </BarraSceltaElenco>
                    <div v-else class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <div class="flex w-full items-center gap-2 sm:max-w-[290px] sm:flex-1">
                                <CasellaTuttiElenco :scelti="scelti.length" :righe="sceglibili.length" @tutti="tutti" @nessuno="nessuno" />
                                <div class="relative min-w-0 flex-1">
                                    <Search
                                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <input
                                        v-model="ricerca"
                                        type="text"
                                        autocomplete="off"
                                        data-campo="cerca-eventi"
                                        placeholder="Cerca evento…"
                                        aria-label="Cerca evento per titolo"
                                        class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                    />
                                    <button
                                        v-if="ricerca"
                                        type="button"
                                        data-azione="azzera-ricerca"
                                        title="Azzera ricerca"
                                        aria-label="Azzera ricerca"
                                        class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                        @click="azzeraRicerca"
                                    >
                                        <X class="size-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>

                            <!-- Il periodo: le scelte veloci, oppure le date dal calendario -->
                            <Popover v-model:open="filtroPeriodoAperto">
                                <PopoverTrigger as-child>
                                    <button
                                        type="button"
                                        data-filtro-periodo
                                        aria-label="Filtra per periodo"
                                        :aria-expanded="filtroPeriodoAperto ? 'true' : 'false'"
                                        class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-[190px]"
                                        :class="filtroPeriodoAperto ? 'border-foreground' : 'border-border hover:border-border/80'"
                                    >
                                        <span
                                            class="inline-flex min-w-0 items-center gap-1.5"
                                            :class="etichettaPeriodo ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'"
                                        >
                                            <Calendar class="size-3.5 shrink-0" aria-hidden="true" />
                                            <span class="truncate">{{ etichettaPeriodo ?? 'Qualsiasi data' }}</span>
                                        </span>
                                        <ChevronDown
                                            class="size-3.5 shrink-0 text-muted-foreground transition-transform duration-150"
                                            :class="filtroPeriodoAperto ? 'rotate-180' : ''"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </PopoverTrigger>
                                <PopoverContent align="start" :class="sceltaDate ? 'w-auto p-0' : 'w-72 p-1'">
                                    <template v-if="!sceltaDate">
                                        <button
                                            v-for="scelta in periodiVeloci"
                                            :key="scelta.chiave"
                                            type="button"
                                            :data-periodo="scelta.chiave"
                                            class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-xs text-foreground transition-colors hover:bg-muted"
                                            :class="etichettaPeriodo === scelta.etichetta ? 'bg-muted font-semibold' : ''"
                                            @click="scegliPeriodo(scelta.da, scelta.a)"
                                        >
                                            <span>{{ scelta.etichetta }}</span>
                                            <Check v-if="etichettaPeriodo === scelta.etichetta" class="size-3.5" aria-hidden="true" />
                                        </button>
                                        <div class="my-1 h-px bg-border" />
                                        <button
                                            type="button"
                                            data-periodo="date"
                                            class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs text-foreground transition-colors hover:bg-muted"
                                            @click="sceltaDate = true"
                                        >
                                            <CalendarDays class="size-3.5" aria-hidden="true" />
                                            <span>Scegli le date…</span>
                                        </button>
                                    </template>
                                    <template v-else>
                                        <div class="flex items-center gap-1.5 border-b border-border px-2 py-1.5">
                                            <button
                                                type="button"
                                                class="inline-flex size-6 cursor-pointer items-center justify-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
                                                aria-label="Torna alle scelte veloci"
                                                @click="sceltaDate = false"
                                            >
                                                <ChevronLeft class="size-3.5" aria-hidden="true" />
                                            </button>
                                            <span class="text-xs font-medium text-foreground">Dal … al …</span>
                                        </div>
                                        <RangeCalendar v-model="intervallo" initial-focus :number-of-months="1" locale="it-IT" />
                                    </template>
                                </PopoverContent>
                            </Popover>

                            <!-- «Tutte le categorie»: il numero accanto è quanti eventi ha nei prossimi 60 giorni -->
                            <FiltroCategorieEvento
                                :categorie="categorie"
                                :scelte="categorieScelte"
                                :conteggi="conteggi_categorie ?? {}"
                                @alterna="alternaCategoria"
                                @pulisci="pulisciCategorie"
                            />
                        </div>

                        <div class="flex items-center justify-between gap-2.5 sm:justify-end">
                            <span data-conteggio-eventi class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                                {{ etichettaConteggio }}
                            </span>
                            <span class="text-xs whitespace-nowrap text-muted-foreground"><span class="max-sm:hidden" aria-hidden="true">· </span>dal più vicino</span>
                        </div>
                    </div>

                    <!-- Le etichette dei filtri accesi -->
                    <div v-if="haChip" data-chip-filtri class="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-2">
                        <BadgeElenco
                            v-if="etichettaPeriodo"
                            data-chip-periodo
                            class="border-border bg-muted/60 text-foreground"
                        >
                            <span>{{ etichettaPeriodo }}</span>
                            <button
                                type="button"
                                class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                                :aria-label="`Togli filtro ${etichettaPeriodo}`"
                                @click="togliPeriodo"
                            >
                                <X class="size-3" aria-hidden="true" />
                            </button>
                        </BadgeElenco>
                        <BadgeElenco
                            v-for="id in categorieScelte"
                            :key="`categoria-${id}`"
                            class="border-border bg-muted/60 text-foreground"
                        >
                            <span>{{ nomeCategoria(id) }}</span>
                            <button
                                type="button"
                                class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                                :aria-label="`Togli filtro ${nomeCategoria(id)}`"
                                @click="alternaCategoria(id)"
                            >
                                <X class="size-3" aria-hidden="true" />
                            </button>
                        </BadgeElenco>
                        <button
                            type="button"
                            data-azione="azzera-filtri"
                            class="cursor-pointer px-1 text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                            @click="azzeraTuttiIFiltri"
                        >
                            Azzera filtri
                        </button>
                    </div>
                </div>

                <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 4: i giorni con i loro eventi, oppure lo stato vuoto -->
                <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                    <div v-if="eventi.length > 0" class="space-y-5">
                        <section v-for="g in giorni" :key="g.giorno" :data-giorno="g.giorno" class="space-y-2.5">
                            <div class="flex flex-wrap items-baseline gap-x-2 px-1">
                                <h2 class="text-sm font-semibold text-foreground">{{ g.titolo }}</h2>
                                <span
                                    data-quanto-manca
                                    class="text-xs font-medium"
                                    :class="{
                                        'text-red-600 dark:text-red-400': g.urgenza === 'passato',
                                        'text-amber-700 dark:text-amber-400': g.urgenza === 'vicino',
                                        'text-muted-foreground': g.urgenza === 'lontano',
                                    }"
                                >
                                    {{ g.manca }}
                                </span>
                            </div>
                            <CardEventoStudio
                                v-for="evento in g.eventi"
                                :key="chiave(evento)"
                                :evento="evento"
                                :sceglibile="sceglibile(evento)"
                                :scelto="scelto(evento)"
                                @scegli="alterna"
                                @modifica="modifica"
                                @elimina="elimina"
                                @approvazione="alternaApprovazione"
                                @persone="apriPersone"
                            />
                        </section>
                    </div>

                    <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <Search v-if="haFiltriAttivi" class="size-5" aria-hidden="true" />
                            <CalendarDays v-else class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-sm font-semibold text-foreground">
                            {{ haFiltriAttivi ? 'Nessun evento trovato con questa ricerca' : 'Niente in agenda nei prossimi 60 giorni' }}
                        </h2>
                        <p class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            <template v-if="haFiltriAttivi">Prova a cambiare il titolo cercato oppure togli i filtri dalla barra qui sopra.</template>
                            <template v-else-if="puoCreare">
                                Con «Nuovo evento» in alto metti in agenda un’assemblea, un intervento, una scadenza. Le scadenze delle rate
                                arrivano da sole, quando si approva un piano rate.
                            </template>
                            <template v-else>Le scadenze delle rate arrivano da sole, quando si approva un piano rate.</template>
                        </p>
                    </div>
                </ElencoInCaricamento>

                <!-- RIGA 5: la paginazione -->
                <div v-if="eventi.length > 0" class="flex justify-end">
                    <BarraPaginazioneElenco
                        :meta="meta"
                        aria-label="Paginazione agenda"
                        @cambia-pagina="cambiaPagina"
                        @cambia-righe="cambiaRighe"
                    />
                </div>
            </div>
        </div>

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="titoloEliminazione"
            :description="testoEliminazione"
            :confirm-text="pulsanteEliminazione"
            cancel-text="Annulla"
            :variant="varianteEliminazione"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <FinestraSerieEvento
            :open="serieAperta"
            :evento="serie?.evento ?? null"
            :azione="serie?.azione ?? 'modifica'"
            @update:open="serieAperta = $event"
            @conferma="confermaSerie"
        />

        <ConfirmDialog
            v-model="confermaEliminaAperta"
            :title="confermaInBlocco.titolo"
            :description="confermaInBlocco.testo"
            :confirm-text="confermaInBlocco.pulsante"
            cancel-text="Annulla"
            :variant="confermaInBlocco.variante"
            :loading="azioneInCorso"
            @confirm="eliminaInBlocco"
        />

        <CassettoPersoneRata :open="cassettoPersoneAperto" :evento="rataDelCassetto" @update:open="cassettoPersoneAperto = $event" />

        <GuidaAgendaStudio :open="guidaAperta" variante="elenco" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
