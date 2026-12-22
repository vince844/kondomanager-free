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
import {
    BookOpen,
    Check,
    ChevronDown,
    FileSpreadsheet,
    FileText,
    Minus,
    Plus,
    Printer,
    Search,
    Send,
    Users,
    X,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import CardAnagraficaStudio from '@/components/anagrafiche/CardAnagraficaStudio.vue';
import CassettoCondominiPersona from '@/components/anagrafiche/CassettoCondominiPersona.vue';
import CassettoUnitaPersona from '@/components/anagrafiche/CassettoUnitaPersona.vue';
import FinestraCondominioInBlocco from '@/components/anagrafiche/FinestraCondominioInBlocco.vue';
import GuidaAnagraficheStudio from '@/components/anagrafiche/GuidaAnagraficheStudio.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import FinestraStampaElenco from '@/components/esporta/FinestraStampaElenco.vue';
import MenuEsporta from '@/components/esporta/MenuEsporta.vue';
import SuggerimentoDellIconaSola from '@/components/SuggerimentoDellIconaSola.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { usePermission } from '@/composables/permissions';
import { useCondomini } from '@/composables/useCondomini';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { useEsportaElenco } from '@/composables/useEsportaElenco';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { PersonaScelta, UnitaInCorso } from '@/lib/anagrafiche/azioniInBlocco';
import { colonneAnagrafiche, type RigaDellaPagina } from '@/lib/esporta/colonneDegliElenchi';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica, UnitaDellaPersona } from '@/types/anagrafiche';
import type { Flash } from '@/types/flash';

type ChiaveCardAnagrafiche = 'tutte' | 'senza_unita' | 'non_convocabili' | 'senza_portale';

interface ConteggiCardAnagrafiche {
    tutte: number;
    senza_unita: number;
    non_convocabili: number;
    senza_portale: number;
}

interface FiltriServer {
    nome?: string | null;
    condominio_id?: Array<string | number> | string | number | null;
    senza_unita?: string | number | boolean | null;
    filtro?: string | null;
}

interface SenzaUnita {
    totale: number;
    condomini: Array<{ id: number; nome: string; persone: number }>;
}

const props = withDefaults(
    defineProps<{
        anagrafiche: Anagrafica[];
        meta: MetaPaginazioneElenco;
        filters?: FiltriServer;
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        senza_unita?: SenzaUnita | null;
        conteggi_card?: ConteggiCardAnagrafiche | null;
        // Le azioni in blocco (decisione 943): prop `Inertia::optional`, chieste quando si apre la finestra del condominio.
        condomini_blocco?: Array<{ id: number; nome: string }> | null;
        unita_in_corso?: UnitaInCorso[] | null;
        // Chi ha ancora quote o saldi in un condominio (Coda 1125): la finestra lo mette fra chi resta.
        quote_o_saldi?: UnitaInCorso[] | null;
        // Le unità di ogni persona della pagina, per id (decisione 1544): «N unità» nel piede della card e il cassetto.
        unita_delle_persone?: Record<string, UnitaDellaPersona[]> | UnitaDellaPersona[] | null;
    }>(),
    {
        filters: () => ({}),
        sort: null,
        direction: null,
        senza_unita: null,
        conteggi_card: null,
        condomini_blocco: null,
        unita_in_corso: null,
        quote_o_saldi: null,
        unita_delle_persone: null,
    },
);

const page = usePage<{
    flash?: { message?: Flash };
    filters?: FiltriServer;
    sort?: string | null;
    direction?: 'asc' | 'desc' | null;
}>();

const flashMessage = computed(() => page.props.flash?.message);
const { hasPermission, generateRoute } = usePermission();
const puoCreare = computed(() => hasPermission([Permission.CREATE_ANAGRAFICHE]));
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const puoScrivere = computed(() => hasPermission([Permission.CREATE_COMUNICAZIONI]));

// Filtri, pagine e ordinamento chiedono al server solo l'elenco e i suoi numeri: il resto della pagina non cambia (12/12/2026). «Senza unità» e i
// numeri delle card dipendono dal condominio scelto, quindi viaggiano con l'elenco.
const SOLO_ELENCO = ['anagrafiche', 'meta', 'filters', 'sort', 'direction', 'senza_unita', 'conteggi_card', 'unita_delle_persone'];
const { inCorso, caricamentoVisibile, vai, filtra, suPaginazione, filtroMostrato, precaricaFiltro } = useTabellaServer(
    () => route(generateRoute('anagrafiche.index')),
    { only: SOLO_ELENCO },
);
const { condomini, isLoading: caricamentoCondomini, loadCondomini } = useCondomini();

// Le 4 card dei numeri (decisione 923): «Senza unità» prende il posto della fascia ambra (decisione 830).
// La card si accende al clic, prima che il server risponda.
const filtroSenzaUnita = computed(() =>
    ['1', 1, true, 'true'].includes(filtroMostrato('senza_unita', page.props.filters?.senza_unita ?? props.filters?.senza_unita ?? null) as never),
);

const cardAttiva = computed<ChiaveCardAnagrafiche>(() => {
    if (filtroSenzaUnita.value) {
        return 'senza_unita';
    }
    const raw = filtroMostrato('filtro', page.props.filters?.filtro ?? props.filters?.filtro ?? null);
    if (raw === 'non_convocabili' || raw === 'senza_portale') {
        return raw;
    }
    return 'tutte';
});

const conteggi = computed<ConteggiCardAnagrafiche>(() => ({
    tutte: props.conteggi_card?.tutte ?? props.meta?.total ?? props.anagrafiche.length,
    senza_unita: props.senza_unita?.totale ?? props.conteggi_card?.senza_unita ?? 0,
    non_convocabili: props.conteggi_card?.non_convocabili ?? 0,
    senza_portale: props.conteggi_card?.senza_portale ?? 0,
}));

const cardRiepilogo = computed<
    Array<{
        chiave: ChiaveCardAnagrafiche;
        etichetta: string;
        pallino: string;
        numero: number;
        predefinita?: boolean;
    }>
>(() => [
    { chiave: 'tutte', etichetta: 'Tutte', pallino: 'bg-foreground', numero: conteggi.value.tutte, predefinita: true },
    { chiave: 'senza_unita', etichetta: 'Senza unità', pallino: 'bg-amber-500', numero: conteggi.value.senza_unita },
    { chiave: 'non_convocabili', etichetta: 'Non convocabili', pallino: 'bg-rose-500', numero: conteggi.value.non_convocabili },
    { chiave: 'senza_portale', etichetta: 'Senza accesso al portale', pallino: 'bg-sky-500', numero: conteggi.value.senza_portale },
]);

/** La card che un clic accende: la stessa card accesa, o «Tutte», tornano a «Tutte». */
function cardDopo(chiave: ChiaveCardAnagrafiche): ChiaveCardAnagrafiche {
    return chiave === 'tutte' || cardAttiva.value === chiave ? 'tutte' : chiave;
}

/** I due parametri delle card: «Senza unità» è `senza_unita=1`, le altre due sono `filtro`; ogni card toglie quello delle altre. */
const filtriDellaCard = (chiave: ChiaveCardAnagrafiche) => ({
    senza_unita: chiave === 'senza_unita' ? 1 : null,
    filtro: chiave === 'non_convocabili' || chiave === 'senza_portale' ? chiave : null,
});

// Il clic passa da `useTabellaServer` come gli altri filtri: tiene ricerca, condomini, righe per pagina e ordinamento, torna a pagina 1, e la
// richiesta è la stessa che si prepara passando sopra la card.
function scegliCard(chiave: ChiaveCardAnagrafiche): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    filtra(filtriDellaCard(prossima));
}

/** Passando sopra una card (o toccandola) la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaCard(chiave: ChiaveCardAnagrafiche): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    precaricaFiltro(filtriDellaCard(prossima));
}

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const cassettoCondominiAperto = ref(false);
const personaCondomini = ref<Anagrafica | null>(null);
const filtroCondominiAperto = ref(false);
const ricercaCondomini = ref('');

const cassettoUnitaAperto = ref(false);
const personaUnita = ref<Anagrafica | null>(null);

/** Le unità della persona; senza la prop (la pagina vecchia in cache) `null`, e la card non mostra il numero. Vuota arriva come `[]`. */
function unitaDi(anagrafica: Anagrafica): UnitaDellaPersona[] | null {
    const tutte = props.unita_delle_persone;
    if (tutte == null) return null;

    return Array.isArray(tutte) ? [] : (tutte[String(anagrafica.id)] ?? []);
}

function apriUnita(anagrafica: Anagrafica): void {
    personaUnita.value = anagrafica;
    cassettoUnitaAperto.value = true;
}

function apriCondomini(anagrafica: Anagrafica): void {
    personaCondomini.value = anagrafica;
    cassettoCondominiAperto.value = true;
}

function leggiFiltroNome(): string {
    const daProp = props.filters?.nome;
    if (typeof daProp === 'string') return daProp;
    const daPagina = page.props.filters?.nome;
    return typeof daPagina === 'string' ? daPagina : '';
}

function leggiFiltroCondomini(): string[] {
    const grezzo = props.filters?.condominio_id ?? page.props.filters?.condominio_id;
    if (Array.isArray(grezzo)) return grezzo.map((v) => String(v)).filter(Boolean);
    if (grezzo !== null && grezzo !== undefined && String(grezzo) !== '') return [String(grezzo)];
    return [];
}

const ricerca = ref(leggiFiltroNome());
const ultimoNomeInviato = ref(ricerca.value.trim());
const condominiSelezionati = ref<string[]>(leggiFiltroCondomini());

watchDebounced(
    ricerca,
    (nuovo) => {
        const pulito = nuovo.trim();
        if (pulito === ultimoNomeInviato.value) {
            return;
        }
        ultimoNomeInviato.value = pulito;
        filtra({
            nome: pulito || null,
            condominio_id: condominiSelezionati.value.length > 0 ? condominiSelezionati.value : null,
        });
    },
    { debounce: 300 },
);

function azzeraRicerca(): void {
    ricerca.value = '';
    if (ultimoNomeInviato.value !== '') {
        ultimoNomeInviato.value = '';
        filtra({
            nome: null,
            condominio_id: condominiSelezionati.value.length > 0 ? condominiSelezionati.value : null,
        });
    }
}

watch(filtroCondominiAperto, (aperto) => {
    if (aperto) {
        ricercaCondomini.value = '';
        loadCondomini();
    }
});

const condominiFiltrati = computed(() => {
    const q = ricercaCondomini.value.trim().toLowerCase();
    if (!q) return condomini.value;
    return condomini.value.filter((c) => c.label.toLowerCase().includes(q));
});

function alternaCondominio(id: string): void {
    const esiste = condominiSelezionati.value.includes(id);
    const prossimo = esiste
        ? condominiSelezionati.value.filter((v) => v !== id)
        : [...condominiSelezionati.value, id];
    condominiSelezionati.value = prossimo;
    filtra({
        nome: ricerca.value.trim() || null,
        condominio_id: prossimo.length > 0 ? prossimo : null,
    });
}

function pulisciCondomini(): void {
    if (condominiSelezionati.value.length === 0) return;
    condominiSelezionati.value = [];
    filtroCondominiAperto.value = false;
    filtra({
        nome: ricerca.value.trim() || null,
        condominio_id: null,
    });
}

function azzeraTuttiIFiltri(): void {
    ricerca.value = '';
    ultimoNomeInviato.value = '';
    condominiSelezionati.value = [];
    filtra({ nome: null, condominio_id: null, senza_unita: null, filtro: null });
}

function nomeCondominioDaId(id: string): string {
    const trovato = condomini.value.find((c) => c.value === id);
    if (trovato) return trovato.label;
    for (const a of props.anagrafiche) {
        const c = (a.condomini ?? []).find((x) => String(x.id) === id);
        if (c) return c.nome;
    }
    return `Condominio #${id}`;
}

const etichettaFiltroCondomini = computed(() => {
    const n = condominiSelezionati.value.length;
    if (n === 0) return 'Tutti i condomini';
    if (n === 1) return nomeCondominioDaId(condominiSelezionati.value[0]);
    return `${n} condomini`;
});

const opzioniOrdine = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'nome:asc', label: 'Nome (A–Z)' },
    { value: 'nome:desc', label: 'Nome (Z–A)' },
    { value: 'indirizzo:asc', label: 'Indirizzo (A–Z)' },
    { value: 'indirizzo:desc', label: 'Indirizzo (Z–A)' },
]);

const colonnaOrdine = computed<'nome' | 'indirizzo'>(() => {
    const col = props.sort ?? page.props.sort ?? 'nome';
    return col === 'indirizzo' ? 'indirizzo' : 'nome';
});

const versoOrdine = computed<'asc' | 'desc'>(() => {
    const dir = props.direction ?? page.props.direction ?? 'asc';
    return dir === 'desc' ? 'desc' : 'asc';
});

const ordineCorrente = computed<string>(() => `${colonnaOrdine.value}:${versoOrdine.value}`);

function cambiaOrdine(valore: string | null): void {
    const [col, dir] = (valore ?? 'nome:asc').split(':');
    vai({
        sort: col || 'nome',
        direction: dir === 'desc' ? 'desc' : 'asc',
        page: 1,
    });
}

function cambiaPagina(pagina: number): void {
    suPaginazione(pagina, props.meta.per_page, props.meta.per_page);
}

function cambiaRighe(righe: number): void {
    suPaginazione(1, righe, props.meta.per_page);
}

const haFiltriAttivi = computed(
    () =>
        Boolean(props.filters?.nome || page.props.filters?.nome) ||
        ricerca.value.trim() !== '' ||
        condominiSelezionati.value.length > 0 ||
        cardAttiva.value !== 'tutte',
);

const etichettaConteggio = computed(() => {
    const totale = props.meta?.total ?? props.anagrafiche.length;
    return totale === 1 ? '1 anagrafica' : `${totale} anagrafiche`;
});

const eliminazione = useConfermaEliminazione<Anagrafica>();

function chiediEliminazione(anagrafica: Anagrafica): void {
    eliminazione.chiedi(anagrafica);
}

function confermaEliminazione(): void {
    eliminazione.conferma((anagrafica) => {
        router.delete(route(generateRoute('anagrafiche.destroy'), { anagrafica: anagrafica.id }), {
            preserveScroll: true,
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

// ── Le azioni in blocco (decisioni 941 e 943) ────────────────────────────────────────────────────────────────────────
// La selezione è della pagina: quando l'elenco cambia restano scelte solo le persone che ci sono ancora, così cambiare
// pagina o filtro la svuota e un'azione la lascia com'è, per farne un'altra sulle stesse persone.
const scelti = ref<number[]>([]);

watch(
    () => props.anagrafiche,
    (righe) => {
        const presenti = new Set(righe.map((a) => Number(a.id)));
        scelti.value = scelti.value.filter((id) => presenti.has(id));
    },
);

// L'id arriva dal server come numero; il tipo `Anagrafica` lo dichiara stringa, quindi si converte una volta qui.
function alternaScelta(anagrafica: Anagrafica): void {
    const id = Number(anagrafica.id);
    scelti.value = scelti.value.includes(id) ? scelti.value.filter((x) => x !== id) : [...scelti.value, id];
}

const personeScelte = computed<PersonaScelta[]>(() =>
    props.anagrafiche
        .filter((a) => scelti.value.includes(Number(a.id)))
        .map((a) => ({ id: Number(a.id), nome: a.nome, condomini: (a.condomini ?? []).map((c) => ({ id: Number(c.id), nome: c.nome })) })),
);
const qualcunaHaCondomini = computed(() => personeScelte.value.some((p) => p.condomini.length > 0));

// Dopo un'azione tornano l'elenco, i numeri delle card e il messaggio; le prop della finestra no.
const PROPS_DOPO_AZIONE = ['anagrafiche', 'meta', 'senza_unita', 'conteggi_card', 'flash'];
const finestraAperta = ref(false);
const finestraTipo = ref<'aggiungi' | 'togli'>('aggiungi');
const caricamentoFinestra = ref(false);
const azioneInCorso = ref(false);

function apriFinestra(tipo: 'aggiungi' | 'togli'): void {
    finestraTipo.value = tipo;
    finestraAperta.value = true;
    caricamentoFinestra.value = true;
    router.reload({
        only: ['condomini_blocco', 'unita_in_corso', 'quote_o_saldi'],
        onFinish: () => {
            caricamentoFinestra.value = false;
        },
    });
}

function confermaFinestra(condominioId: number): void {
    azioneInCorso.value = true;
    const rotta = finestraTipo.value === 'aggiungi' ? 'anagrafiche.aggiungi-condominio-in-blocco' : 'anagrafiche.togli-condominio-in-blocco';
    router.post(route(generateRoute(rotta)), { ids: scelti.value, condominio_id: condominioId }, {
        preserveScroll: true,
        only: PROPS_DOPO_AZIONE,
        onSuccess: () => {
            finestraAperta.value = false;
        },
        onFinish: () => {
            azioneInCorso.value = false;
        },
    });
}

// «Esporta» e «Stampa» (decisione 1466): tutto l'elenco con i filtri di ora, o le righe scelte.
const esporta = useEsportaElenco({
    elenco: 'anagrafiche',
    rottaElenco: generateRoute('anagrafiche.esporta-elenco'),
    rottaScelte: generateRoute('anagrafiche.esporta-in-blocco'),
    filtri: () => props.filters,
    ordine: () => ({ sort: props.sort, direction: props.direction }),
    totale: () => props.meta?.total ?? props.anagrafiche.length,
    scelti: () => scelti.value,
    righe: () => props.anagrafiche as unknown as RigaDellaPagina[],
});
const { finestraAperta: stampaAperta } = esporta;
const colonneStampa = colonneAnagrafiche();
const urlScrivi = computed(() => route(generateRoute('comunicazioni.create'), { anagrafiche: scelti.value }));

const CLASSE_AZIONE_BLOCCO =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:opacity-60';

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if (condominiSelezionati.value.length > 0) {
        loadCondomini();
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
    <Head :title="trans('anagrafiche.header.list_residents_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">{{ trans('anagrafiche.header.list_residents_title') }}</h1>

                <!-- RIGA 1: Azioni (decisione 916: Nuova anagrafica e Guida nera alti 30 px) -->
                <!-- Sotto i 640 pixel (decisione 1482): il pulsante principale, poi i pulsanti corti, poi «Esporta» e «Guida» con la sola icona
                     (`max-sm:order-*`); i pulsanti lunghi vanno sotto, a tutta larghezza. Dal computer l'ordine e i pulsanti sono quelli di prima. -->
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2">
                    <MenuEsporta
                        :conteggio="esporta.conteggio.value"
                        :url-excel="esporta.urlExcel.value"
                        :url-csv="esporta.urlCsv.value"
                        riga-excel="I codici fiscali e i telefoni restano come sono"
                        @stampa="esporta.apriStampa('elenco')"
                    />

                    <Link
                        v-if="puoCreare"
                        :href="route(generateRoute('anagrafiche.create'))"
                        data-azione="nuova-anagrafica"
                        class="inline-flex h-[30px] flex-1 cursor-pointer max-sm:order-1 items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:flex-none dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Nuova anagrafica</span>
                    </Link>

                    <SuggerimentoDellIconaSola testo="Guida">
                        <button
                            type="button"
                            data-azione="guida"
                            class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 max-sm:order-4 max-sm:w-[30px] max-sm:gap-0 max-sm:px-0 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            @click="guidaAperta = true"
                        >
                            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                            <span class="max-sm:sr-only">Guida</span>
                        </button>
                    </SuggerimentoDellIconaSola>
                </div>

                <!-- RIGA 2: Le 4 card dei numeri (decisione 923; «Senza unità» prende il posto della fascia ambra) -->
                <div
                    data-card-riepilogo="anagrafiche"
                    role="group"
                    aria-label="Filtri rapidi anagrafiche"
                    class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 sm:gap-3"
                >
                    <button
                        v-for="card in cardRiepilogo"
                        :key="card.chiave"
                        type="button"
                        :data-card-filtro="card.chiave"
                        :aria-pressed="cardAttiva === card.chiave ? 'true' : 'false'"
                        class="flex cursor-pointer items-start justify-between gap-2 rounded-xl border bg-card px-3.5 py-2.5 text-left shadow-2xs transition-all hover:bg-muted/35 sm:px-4 sm:py-3"
                        :class="cardAttiva === card.chiave ? 'border-foreground ring-1 ring-foreground' : 'border-border'"
                        @click="scegliCard(card.chiave)"
                        @pointerenter="preparaCard(card.chiave)"
                        @focus="preparaCard(card.chiave)"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 text-xs leading-snug font-medium text-muted-foreground">
                                <span class="size-2 shrink-0 rounded-full" :class="card.pallino" aria-hidden="true" />
                                <span>{{ card.etichetta }}</span>
                            </div>
                            <div
                                class="mt-1 text-xl font-bold tracking-tight tabular-nums sm:text-2xl"
                                :class="card.numero === 0 && !card.predefinita ? 'text-muted-foreground' : 'text-foreground'"
                            >
                                {{ card.numero }}
                            </div>
                        </div>
                        <span
                            v-if="cardAttiva === card.chiave && !card.predefinita"
                            class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-neutral-950 text-white dark:bg-white dark:text-neutral-950"
                            aria-hidden="true"
                        >
                            <X class="size-3" />
                        </span>
                    </button>
                </div>

                <!-- RIGA 3: Ricerca per nome (una sola crocetta), filtro multiplo condomini, conteggio e ordinamento -->
                <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                    <!-- La selezione (decisione 944): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                    <BarraSceltaElenco
                        v-if="scelti.length > 0"
                        :scelti="scelti.length"
                        :righe="anagrafiche.length"
                        @tutti="scelti = anagrafiche.map((a) => Number(a.id))"
                        @nessuno="scelti = []"
                    >
                        <button
                            v-if="puoModificare"
                            type="button"
                            data-azione-blocco="aggiungi"
                            :disabled="azioneInCorso"
                            :class="CLASSE_AZIONE_BLOCCO"
                            @click="apriFinestra('aggiungi')"
                        >
                            <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Aggiungi a un condominio</span>
                        </button>
                        <button
                            v-if="puoModificare && qualcunaHaCondomini"
                            type="button"
                            data-azione-blocco="togli"
                            :disabled="azioneInCorso"
                            :class="CLASSE_AZIONE_BLOCCO"
                            @click="apriFinestra('togli')"
                        >
                            <Minus class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Togli da un condominio</span>
                        </button>
                        <Link v-if="puoScrivere" :href="urlScrivi" data-azione-blocco="scrivi" :class="CLASSE_AZIONE_BLOCCO">
                            <Send class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Scrivi una comunicazione</span>
                        </Link>
                        <a :href="esporta.urlSceltiExcel.value" data-azione-blocco="excel" :class="CLASSE_AZIONE_BLOCCO">
                            <FileSpreadsheet class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Excel</span>
                        </a>
                        <a :href="esporta.urlSceltiCsv.value" data-azione-blocco="csv" :class="CLASSE_AZIONE_BLOCCO">
                            <FileText class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>CSV</span>
                        </a>
                        <button type="button" data-azione-blocco="stampa" :class="CLASSE_AZIONE_BLOCCO" @click="esporta.apriStampa('scelte')">
                            <Printer class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Stampa</span>
                        </button>
                    </BarraSceltaElenco>
                    <div v-else class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                            <div class="flex w-full items-center gap-2 sm:max-w-[340px] sm:flex-1">
                                <CasellaTuttiElenco
                                    :scelti="scelti.length"
                                    :righe="anagrafiche.length"
                                    @tutti="scelti = anagrafiche.map((a) => Number(a.id))"
                                    @nessuno="scelti = []"
                                />
                                <div class="relative min-w-0 flex-1">
                                    <Search
                                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <input
                                        v-model="ricerca"
                                        type="text"
                                        autocomplete="off"
                                        data-campo="cerca-anagrafiche"
                                        :placeholder="trans('anagrafiche.table.filter')"
                                        aria-label="Filtra anagrafiche per nome"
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

                            <!-- Filtro multiplo «Tutti i condomini» (come nelle segnalazioni, senza icona palazzo) -->
                            <Popover v-model:open="filtroCondominiAperto">
                                <PopoverTrigger as-child>
                                    <button
                                        type="button"
                                        data-filtro-condomini
                                        aria-label="Filtra per condominio"
                                        :aria-expanded="filtroCondominiAperto ? 'true' : 'false'"
                                        class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-[215px]"
                                        :class="
                                            filtroCondominiAperto
                                                ? 'border-foreground'
                                                : 'border-border hover:border-border/80'
                                        "
                                    >
                                        <span
                                            class="min-w-0 truncate"
                                            :class="
                                                condominiSelezionati.length > 0
                                                    ? 'font-medium text-foreground tabular-nums'
                                                    : 'font-normal text-muted-foreground'
                                            "
                                        >
                                            {{ etichettaFiltroCondomini }}
                                        </span>
                                        <span class="inline-flex shrink-0 items-center gap-0.5 text-muted-foreground">
                                            <span
                                                v-if="condominiSelezionati.length > 0"
                                                role="button"
                                                tabindex="0"
                                                data-azione="azzera-condomini"
                                                title="Azzera filtro condomini"
                                                aria-label="Azzera filtro condomini"
                                                class="inline-flex size-[18px] items-center justify-center rounded hover:bg-muted hover:text-foreground"
                                                @pointerdown.stop
                                                @click.stop.prevent="pulisciCondomini"
                                                @keydown.enter.stop.prevent="pulisciCondomini"
                                                @keydown.space.stop.prevent="pulisciCondomini"
                                            >
                                                <X class="size-3" aria-hidden="true" />
                                            </span>
                                            <ChevronDown
                                                class="size-3.5 transition-transform duration-150"
                                                :class="filtroCondominiAperto ? 'rotate-180' : ''"
                                                aria-hidden="true"
                                            />
                                        </span>
                                    </button>
                                </PopoverTrigger>
                                <PopoverContent align="start" class="w-72 p-0">
                                    <div class="border-b border-border p-2">
                                        <input
                                            v-model="ricercaCondomini"
                                            type="text"
                                            autocomplete="off"
                                            placeholder="Cerca condominio…"
                                            aria-label="Cerca condominio nel filtro"
                                            class="h-8 w-full rounded-md border border-border bg-card px-2.5 text-xs text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        />
                                    </div>
                                    <div class="max-h-56 overflow-y-auto p-1">
                                        <p v-if="caricamentoCondomini" class="px-2.5 py-3 text-center text-xs text-muted-foreground">
                                            Caricamento condomini…
                                        </p>
                                        <p v-else-if="condominiFiltrati.length === 0" class="px-2.5 py-3 text-center text-xs text-muted-foreground">
                                            Nessun condominio trovato.
                                        </p>
                                        <button
                                            v-for="opzione in condominiFiltrati"
                                            :key="opzione.value"
                                            type="button"
                                            data-opzione-condominio
                                            class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                                            @click="alternaCondominio(opzione.value)"
                                        >
                                            <span
                                                class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
                                                :class="
                                                    condominiSelezionati.includes(opzione.value)
                                                        ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                                        : 'border-border bg-card'
                                                "
                                            >
                                                <Check v-if="condominiSelezionati.includes(opzione.value)" class="size-3" aria-hidden="true" />
                                            </span>
                                            <span class="truncate text-foreground">{{ opzione.label }}</span>
                                        </button>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border px-2.5 py-1.5 text-xs text-muted-foreground">
                                        <span class="tabular-nums">{{ condomini.length }} condomini</span>
                                        <button
                                            v-if="condominiSelezionati.length > 0"
                                            type="button"
                                            class="cursor-pointer font-medium text-foreground hover:underline"
                                            @click="pulisciCondomini"
                                        >
                                            Pulisci
                                        </button>
                                    </div>
                                </PopoverContent>
                            </Popover>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2.5 sm:flex-nowrap sm:justify-end sm:gap-3">
                            <span
                                data-conteggio-anagrafiche
                                class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ etichettaConteggio }}
                            </span>

                            <div class="w-[195px] max-w-full shrink-0">
                                <MenuFiltroSelect
                                    :model-value="ordineCorrente"
                                    :options="opzioniOrdine"
                                    placeholder="Ordina elenco"
                                    aria-label="Ordina elenco anagrafiche"
                                    :searchable="false"
                                    :clearable="false"
                                    compatto
                                    @update:model-value="cambiaOrdine"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Chip filtri attivi -->
                    <div v-if="condominiSelezionati.length > 0" class="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-2">
                        <BadgeElenco
                            v-for="cid in condominiSelezionati"
                            :key="cid"
                            class="border-border bg-muted/60 text-foreground"
                        >
                            <span>{{ nomeCondominioDaId(cid) }}</span>
                            <button
                                type="button"
                                class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                                :aria-label="`Togli filtro ${nomeCondominioDaId(cid)}`"
                                @click="alternaCondominio(cid)"
                            >
                                <X class="size-3" aria-hidden="true" />
                            </button>
                        </BadgeElenco>
                        <button
                            type="button"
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

                <!-- RIGA 5: Card anagrafiche (senza tabella né intestazioni) oppure stato vuoto senza pulsanti -->
                <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                    <div v-if="anagrafiche.length > 0" class="space-y-3">
                        <CardAnagraficaStudio
                            v-for="anagrafica in anagrafiche"
                            :key="anagrafica.id"
                            :anagrafica="anagrafica"
                            sceglibile
                            :scelto="scelti.includes(Number(anagrafica.id))"
                            @scegli="alternaScelta"
                            @elimina="chiediEliminazione"
                            :numero-unita="unitaDi(anagrafica)?.length ?? null"
                            @condomini="apriCondomini"
                            @unita="apriUnita"
                        />
                    </div>

                    <div
                        v-else
                        data-stato-vuoto
                        class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs"
                    >
                        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <Search v-if="haFiltriAttivi" class="size-5" aria-hidden="true" />
                            <Users v-else class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-sm font-semibold text-foreground">
                            {{
                                haFiltriAttivi
                                    ? 'Nessuna persona trovata con questa ricerca'
                                    : trans('anagrafiche.dialogs.no_residents_created')
                            }}
                        </h2>
                        <p
                            v-if="haFiltriAttivi"
                            class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground"
                        >
                            Prova a modificare il nome cercato oppure togli i filtri dalla barra qui sopra.
                        </p>
                        <p
                            v-else-if="puoCreare"
                            class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground"
                        >
                            Usa il pulsante «Nuova anagrafica» in alto per registrare la prima persona nella rubrica dello studio.
                        </p>
                    </div>
                </ElencoInCaricamento>

                <!-- RIGA 6: Paginazione con selettore righe per pagina -->
                <BarraPaginazioneElenco
                    :meta="meta"
                    aria-label="Paginazione anagrafiche"
                    @cambia-pagina="cambiaPagina"
                    @cambia-righe="cambiaRighe"
                />
            </div>
        </div>

        <CassettoCondominiPersona
            v-model:open="cassettoCondominiAperto"
            :anagrafica="personaCondomini"
        />

        <CassettoUnitaPersona
            v-model:open="cassettoUnitaAperto"
            :anagrafica="personaUnita"
            :unita="personaUnita ? (unitaDi(personaUnita) ?? []) : []"
        />

        <FinestraCondominioInBlocco
            v-model:open="finestraAperta"
            :tipo="finestraTipo"
            :persone="personeScelte"
            :condomini="caricamentoFinestra ? null : condomini_blocco"
            :unita="caricamentoFinestra ? null : unita_in_corso"
            :quote-o-saldi="caricamentoFinestra ? null : quote_o_saldi"
            :in-corso="azioneInCorso"
            @conferma="confermaFinestra"
        />

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="eliminazione.daEliminare.value ? `Eliminare «${eliminazione.daEliminare.value.nome}»?` : 'Eliminare l’anagrafica?'"
            confirm-text="Elimina"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            :description="trans('anagrafiche.dialogs.delete_resident_description')"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <FinestraStampaElenco v-model:open="stampaAperta" :colonne="colonneStampa" v-bind="esporta.finestra.value" />

        <GuidaAnagraficheStudio
            :open="guidaAperta"
            variante="elenco"
            @update:open="guidaAperta = $event"
        />
    </AppLayout>
</template>
