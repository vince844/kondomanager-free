<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'elenco dei fornitori a card (decisioni 925 e 926), sul modello dell'elenco delle anagrafiche.
 *
 * - Le 4 card: «Tutti», «Da pagare», «Senza IBAN», «Con ritenuta» (parametro `card`, una alla volta).
 * - La barra: ricerca per ragione sociale, «Tutte le categorie», «Tutti i condomini», il menu «Filtri» a gruppi.
 * - Ogni fornitore è una `CardFornitoreStudio`; con due o più referenti si apre il cassetto.
 * - Con la casella di ogni card si scelgono più fornitori: la riga dei filtri diventa la barra con «Categoria» ed
 *   «Esporta CSV» (decisione 946).
 * - Eliminare: il server rifiuta chi ha fatture (`FornitoreController::destroy`), e qui la finestra lo dice prima,
 *   senza il pulsante, con il consiglio di metterlo «Cessato».
 *
 * Le regole delle card e dei filtri sono nel server (`App\Services\Fornitori\CardElencoFornitori`): la pagina manda
 * le scelte e mostra i numeri che riceve.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, ChevronDown, Plus, Search, Tags, Truck, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import FinestraStampaElenco from '@/components/esporta/FinestraStampaElenco.vue';
import MenuEsporta from '@/components/esporta/MenuEsporta.vue';
import SuggerimentoDellIconaSola from '@/components/SuggerimentoDellIconaSola.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import MenuFiltriAGruppi, { type GruppoFiltri } from '@/components/MenuFiltriAGruppi.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import AzioniInBloccoFornitori from '@/components/fornitori/AzioniInBloccoFornitori.vue';
import CardFornitoreStudio from '@/components/fornitori/CardFornitoreStudio.vue';
import CassettoReferentiFornitore from '@/components/fornitori/CassettoReferentiFornitore.vue';
import GuidaFornitoriStudio from '@/components/fornitori/GuidaFornitoriStudio.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { usePermission } from '@/composables/permissions';
import { useCondomini } from '@/composables/useCondomini';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { useEsportaElenco } from '@/composables/useEsportaElenco';
import { useSceltaElenco } from '@/composables/useSceltaElenco';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { colonneFornitori, type RigaDellaPagina } from '@/lib/esporta/colonneDegliElenchi';
import type { BreadcrumbItem } from '@/types';
import type { Flash } from '@/types/flash';
import type { Fornitore } from '@/types/fornitori';
import { AlertDialogCancel } from 'reka-ui';
import { FILA_PULSANTI, PULSANTE_CHIARO } from '@/lib/finestre/pulsanti';

type ChiaveCard = 'tutti' | 'da_pagare' | 'senza_iban' | 'con_ritenuta';

interface ConteggiCard {
    tutti: number;
    da_pagare: number;
    senza_iban: number;
    con_ritenuta: number;
}

type Elenco = Array<string | number> | string | number | null | undefined;

interface FiltriServer {
    ragione_sociale?: string | null;
    categoria_id?: Elenco;
    card?: string | null;
    filtri?: Elenco;
    condominio_id?: Elenco;
}

const props = withDefaults(
    defineProps<{
        fornitori: Fornitore[];
        meta: MetaPaginazioneElenco;
        categorie?: Array<{ id: number; name: string }>;
        filters?: FiltriServer;
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        conteggi_card?: ConteggiCard | null;
        conteggi_filtri?: Record<string, number> | null;
        fornitori_per_condominio?: Record<string, number> | null;
    }>(),
    {
        categorie: () => [],
        filters: () => ({}),
        sort: null,
        direction: null,
        conteggi_card: null,
        conteggi_filtri: null,
        fornitori_per_condominio: null,
    },
);

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { hasPermission, generateRoute } = usePermission();
const puoCreare = computed(() => hasPermission([Permission.CREATE_ANAGRAFICHE]));

// Filtri, pagine e ordinamento chiedono al server solo l'elenco e i suoi numeri: il resto della pagina non cambia (12/12/2026).
const SOLO_ELENCO = ['fornitori', 'meta', 'filters', 'sort', 'direction', 'conteggi_card', 'conteggi_filtri'];
const { inCorso, caricamentoVisibile, vai, filtra, suPaginazione, filtroMostrato, precaricaFiltro } = useTabellaServer(
    () => route(generateRoute('fornitori.index')),
    { only: SOLO_ELENCO },
);
const { condomini, isLoading: caricamentoCondomini, loadCondomini } = useCondomini();

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

function comeElenco(grezzo: Elenco): string[] {
    if (Array.isArray(grezzo)) return grezzo.map((v) => String(v)).filter(Boolean);
    if (grezzo !== null && grezzo !== undefined && String(grezzo) !== '') return [String(grezzo)];
    return [];
}

// ── Le 4 card dei numeri ─────────────────────────────────────────────────────────────────────────────────────────
const cardAttiva = computed<ChiaveCard>(() => {
    // La card si accende al clic, prima che il server risponda.
    const c = filtroMostrato('card', props.filters?.card ?? null);
    return c === 'da_pagare' || c === 'senza_iban' || c === 'con_ritenuta' ? c : 'tutti';
});

const conteggi = computed<ConteggiCard>(() => ({
    tutti: props.conteggi_card?.tutti ?? props.meta?.total ?? props.fornitori.length,
    da_pagare: props.conteggi_card?.da_pagare ?? 0,
    senza_iban: props.conteggi_card?.senza_iban ?? 0,
    con_ritenuta: props.conteggi_card?.con_ritenuta ?? 0,
}));

const cardRiepilogo = computed(() => [
    { chiave: 'tutti' as const, etichetta: 'Tutti', pallino: 'bg-foreground', numero: conteggi.value.tutti, predefinita: true },
    { chiave: 'da_pagare' as const, etichetta: 'Da pagare', pallino: 'bg-amber-500', numero: conteggi.value.da_pagare, predefinita: false },
    { chiave: 'senza_iban' as const, etichetta: 'Senza IBAN', pallino: 'bg-sky-500', numero: conteggi.value.senza_iban, predefinita: false },
    { chiave: 'con_ritenuta' as const, etichetta: 'Con ritenuta', pallino: 'bg-rose-500', numero: conteggi.value.con_ritenuta, predefinita: false },
]);

/** La card che un clic accende: la stessa card accesa, o «Tutti», tornano a «Tutti». */
function cardDopo(chiave: ChiaveCard): ChiaveCard {
    return chiave === 'tutti' || cardAttiva.value === chiave ? 'tutti' : chiave;
}

function scegliCard(chiave: ChiaveCard): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    filtra({ card: prossima === 'tutti' ? null : prossima });
}

/** Passando sopra una card (o toccandola) la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaCard(chiave: ChiaveCard): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    precaricaFiltro({ card: prossima === 'tutti' ? null : prossima });
}

// ── Ricerca per ragione sociale ──────────────────────────────────────────────────────────────────────────────────
const ricerca = ref(typeof props.filters?.ragione_sociale === 'string' ? props.filters.ragione_sociale : '');
const ultimaRicercaInviata = ref(ricerca.value.trim());

watchDebounced(
    ricerca,
    (nuovo) => {
        const pulito = nuovo.trim();
        if (pulito === ultimaRicercaInviata.value) return;
        ultimaRicercaInviata.value = pulito;
        filtra({ ragione_sociale: pulito || null });
    },
    { debounce: 300 },
);

function azzeraRicerca(): void {
    ricerca.value = '';
    if (ultimaRicercaInviata.value !== '') {
        ultimaRicercaInviata.value = '';
        filtra({ ragione_sociale: null });
    }
}

// ── «Tutte le categorie» ─────────────────────────────────────────────────────────────────────────────────────────
const categorieScelte = ref<string[]>(comeElenco(props.filters?.categoria_id));
const filtroCategorieAperto = ref(false);
const ricercaCategorie = ref('');

watch(filtroCategorieAperto, (aperto) => {
    if (aperto) ricercaCategorie.value = '';
});

const categorieFiltrate = computed(() => {
    const q = ricercaCategorie.value.trim().toLowerCase();
    return q ? props.categorie.filter((c) => c.name.toLowerCase().includes(q)) : props.categorie;
});

function nomeCategoria(id: string): string {
    return props.categorie.find((c) => String(c.id) === id)?.name ?? `Categoria #${id}`;
}

const etichettaCategorie = computed(() => {
    const n = categorieScelte.value.length;
    if (n === 0) return 'Tutte le categorie';
    if (n === 1) return nomeCategoria(categorieScelte.value[0]);
    return `${n} categorie`;
});

function alternaCategoria(id: string): void {
    const prossime = categorieScelte.value.includes(id)
        ? categorieScelte.value.filter((v) => v !== id)
        : [...categorieScelte.value, id];
    categorieScelte.value = prossime;
    filtra({ categoria_id: prossime.length > 0 ? prossime : null });
}

function pulisciCategorie(): void {
    if (categorieScelte.value.length === 0) return;
    categorieScelte.value = [];
    filtroCategorieAperto.value = false;
    filtra({ categoria_id: null });
}

// ── «Tutti i condomini»: i fornitori con almeno una fattura nei condomini scelti ─────────────────────────────────
const condominiScelti = ref<string[]>(comeElenco(props.filters?.condominio_id));
const filtroCondominiAperto = ref(false);
const ricercaCondomini = ref('');

watch(filtroCondominiAperto, (aperto) => {
    if (aperto) {
        ricercaCondomini.value = '';
        loadCondomini();
    }
});

const condominiFiltrati = computed(() => {
    const q = ricercaCondomini.value.trim().toLowerCase();
    return q ? condomini.value.filter((c) => c.label.toLowerCase().includes(q)) : condomini.value;
});

function fornitoriNelCondominio(id: string): number {
    return Number(props.fornitori_per_condominio?.[id] ?? 0);
}

function nomeCondominio(id: string): string {
    return condomini.value.find((c) => c.value === id)?.label ?? `Condominio #${id}`;
}

const etichettaCondomini = computed(() => {
    const n = condominiScelti.value.length;
    if (n === 0) return 'Tutti i condomini';
    if (n === 1) return nomeCondominio(condominiScelti.value[0]);
    return `${n} condomini`;
});

function alternaCondominio(id: string): void {
    const prossimi = condominiScelti.value.includes(id)
        ? condominiScelti.value.filter((v) => v !== id)
        : [...condominiScelti.value, id];
    condominiScelti.value = prossimi;
    filtra({ condominio_id: prossimi.length > 0 ? prossimi : null });
}

function pulisciCondomini(): void {
    if (condominiScelti.value.length === 0) return;
    condominiScelti.value = [];
    filtroCondominiAperto.value = false;
    filtra({ condominio_id: null });
}

// ── Il menu «Filtri» (decisione 926) ─────────────────────────────────────────────────────────────────────────────
const vociScelte = ref<string[]>(comeElenco(props.filters?.filtri));

const gruppiFiltri = computed<GruppoFiltri[]>(() => {
    const n = (voce: string) => props.conteggi_filtri?.[voce] ?? null;
    return [
        {
            chiave: 'da_sistemare',
            titolo: 'Da sistemare',
            voci: [
                { valore: 'senza_categoria', etichetta: 'Senza categoria', numero: n('senza_categoria') },
                { valore: 'senza_contatti', etichetta: 'Senza contatti', numero: n('senza_contatti') },
                { valore: 'senza_piva_cf', etichetta: 'Senza P.IVA né codice fiscale', numero: n('senza_piva_cf') },
            ],
        },
        {
            chiave: 'fatture',
            titolo: 'Fatture',
            voci: [
                { valore: 'scadute', etichetta: 'Con fatture scadute', numero: n('scadute') },
                { valore: 'senza_fatture', etichetta: 'Nessuna fattura', numero: n('senza_fatture') },
            ],
        },
        {
            chiave: 'fisco',
            titolo: 'Fisco',
            voci: [
                { valore: 'forfetari', etichetta: 'Regime forfetario', numero: n('forfetari') },
                { valore: 'non_residenti', etichetta: 'Non residenti in Italia', numero: n('non_residenti') },
            ],
        },
        {
            chiave: 'stato',
            titolo: 'Stato',
            voci: [
                { valore: 'stato_attivo', etichetta: 'Attivi', numero: n('stato_attivo') },
                { valore: 'stato_sospeso', etichetta: 'Sospesi', numero: n('stato_sospeso') },
                { valore: 'stato_cessato', etichetta: 'Cessati', numero: n('stato_cessato') },
            ],
        },
    ];
});

function etichettaVoce(valore: string): string {
    for (const gruppo of gruppiFiltri.value) {
        const voce = gruppo.voci.find((v) => v.valore === valore);
        if (voce) return gruppo.chiave === 'stato' ? `Stato: ${voce.etichetta.toLowerCase()}` : voce.etichetta;
    }
    return valore;
}

function cambiaFiltri(voci: string[]): void {
    vociScelte.value = voci;
    filtra({ filtri: voci.length > 0 ? voci : null });
}

function togliVoce(valore: string): void {
    cambiaFiltri(vociScelte.value.filter((v) => v !== valore));
}

// ── Azzera tutto, ordine, paginazione ────────────────────────────────────────────────────────────────────────────
const haChip = computed(
    () => categorieScelte.value.length > 0 || condominiScelti.value.length > 0 || vociScelte.value.length > 0,
);

const haFiltriAttivi = computed(() => haChip.value || ricerca.value.trim() !== '' || cardAttiva.value !== 'tutti');

function azzeraTuttiIFiltri(): void {
    ricerca.value = '';
    ultimaRicercaInviata.value = '';
    categorieScelte.value = [];
    condominiScelti.value = [];
    vociScelte.value = [];
    filtra({ ragione_sociale: null, categoria_id: null, condominio_id: null, filtri: null, card: null });
}

const opzioniOrdine: OpzioneFiltroSelect[] = [
    { value: 'ragione_sociale:asc', label: 'Ragione sociale (A–Z)' },
    { value: 'ragione_sociale:desc', label: 'Ragione sociale (Z–A)' },
    { value: 'categoria:asc', label: 'Categoria (A–Z)' },
    { value: 'categoria:desc', label: 'Categoria (Z–A)' },
    { value: 'indirizzo:asc', label: 'Indirizzo (A–Z)' },
    { value: 'indirizzo:desc', label: 'Indirizzo (Z–A)' },
];

const ordineCorrente = computed(() => {
    const colonna = ['ragione_sociale', 'categoria', 'indirizzo'].includes(props.sort ?? '') ? props.sort : 'ragione_sociale';
    return `${colonna}:${props.direction === 'desc' ? 'desc' : 'asc'}`;
});

function cambiaOrdine(valore: string | null): void {
    const [colonna, verso] = (valore ?? 'ragione_sociale:asc').split(':');
    vai({ sort: colonna || 'ragione_sociale', direction: verso === 'desc' ? 'desc' : 'asc', page: 1 });
}

function cambiaPagina(pagina: number): void {
    suPaginazione(pagina, props.meta.per_page, props.meta.per_page);
}

function cambiaRighe(righe: number): void {
    suPaginazione(1, righe, props.meta.per_page);
}

const etichettaConteggio = computed(() => {
    const totale = props.meta?.total ?? props.fornitori.length;
    return totale === 1 ? '1 fornitore' : `${totale} fornitori`;
});

// ── Referenti ed eliminazione ────────────────────────────────────────────────────────────────────────────────────
const cassettoReferentiAperto = ref(false);
const fornitoreReferenti = ref<Fornitore | null>(null);

function apriReferenti(fornitore: Fornitore): void {
    fornitoreReferenti.value = fornitore;
    cassettoReferentiAperto.value = true;
}

const eliminazione = useConfermaEliminazione<Fornitore>();
const bloccoAperto = ref(false);
const fornitoreBloccato = ref<Fornitore | null>(null);
const fattureBloccate = computed(() => Number(fornitoreBloccato.value?.fatture_count ?? 0));

function chiediEliminazione(fornitore: Fornitore): void {
    // Con fatture registrate il server rifiuta: la finestra lo dice subito, senza il pulsante «Elimina».
    if (Number(fornitore.fatture_count ?? 0) > 0) {
        fornitoreBloccato.value = fornitore;
        bloccoAperto.value = true;
        return;
    }
    eliminazione.chiedi(fornitore);
}

const titoloEliminazione = computed(() =>
    eliminazione.daEliminare.value ? `Eliminare «${eliminazione.daEliminare.value.ragione_sociale}»?` : 'Eliminare il fornitore?',
);

function confermaEliminazione(): void {
    eliminazione.conferma((fornitore) => {
        router.delete(route(generateRoute('fornitori.destroy'), { fornitore: fornitore.id }), {
            preserveScroll: true,
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

// ── Le azioni in blocco (decisione 946) ──────────────────────────────────────────────────────────────────────────────
// La categoria aspetta il server, che dice per quanti; ricarica l'elenco, i numeri e il messaggio.
const PROPS_DOPO_AZIONE = ['fornitori', 'meta', 'conteggi_card', 'conteggi_filtri', 'flash'];
const { scelti, scelte, inCorso: azioneInCorso, scelto, alterna, tutti, nessuno, invia } = useSceltaElenco(() => props.fornitori);

function categoriaInBlocco(categoriaId: number | null): void {
    invia(route(generateRoute('fornitori.categoria-in-blocco')), { categoria_id: categoriaId }, { only: PROPS_DOPO_AZIONE, tag: 'fornitori-elenco' });
}

// «Esporta» e «Stampa» (decisione 1466): tutto l'elenco con i filtri di ora, o le righe scelte.
const esporta = useEsportaElenco({
    elenco: 'fornitori',
    rottaElenco: generateRoute('fornitori.esporta-elenco'),
    rottaScelte: generateRoute('fornitori.esporta-in-blocco'),
    filtri: () => props.filters,
    ordine: () => ({ sort: props.sort, direction: props.direction }),
    totale: () => props.meta?.total ?? props.fornitori.length,
    scelti: () => scelti.value,
    righe: () => props.fornitori as unknown as RigaDellaPagina[],
});
const { finestraAperta: stampaAperta } = esporta;
const colonneStampa = colonneFornitori();

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if (condominiScelti.value.length > 0) loadCondomini();
    if (flashMessage.value) scrollToTop();
});

watch(flashMessage, (nuovo) => {
    if (nuovo) scrollToTop();
});
</script>

<template>
    <Head :title="trans('fornitori.header.list_fornitori_title')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">{{ trans('fornitori.header.list_fornitori_title') }}</h1>

                <!-- RIGA 1: Nuovo fornitore, Categorie, Guida (ultima) -->
                <!-- Sotto i 640 pixel (decisione 1482): il pulsante principale, poi i pulsanti corti, poi «Esporta» e «Guida» con la sola icona
                     (`max-sm:order-*`); i pulsanti lunghi vanno sotto, a tutta larghezza. Dal computer l'ordine e i pulsanti sono quelli di prima. -->
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2">
                    <MenuEsporta
                        :conteggio="esporta.conteggio.value"
                        :url-excel="esporta.urlExcel.value"
                        :url-csv="esporta.urlCsv.value"
                        riga-excel="Le partite IVA, i codici fiscali e i telefoni restano come sono"
                        @stampa="esporta.apriStampa('elenco')"
                    />
                    <Link
                        v-if="puoCreare"
                        :href="route(generateRoute('fornitori.create'))"
                        data-azione="nuovo-fornitore"
                        class="inline-flex h-[30px] flex-1 cursor-pointer max-sm:order-1 items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:flex-none dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Nuovo fornitore</span>
                    </Link>
                    <Link
                        :href="route(generateRoute('categorie-fornitore.index'))"
                        data-azione="categorie"
                        class="inline-flex h-[30px] shrink-0 items-center max-sm:order-2 gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <Tags class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Categorie</span>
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

                <!-- RIGA 2: Le 4 card dei numeri (decisione 926) -->
                <div
                    v-if="conteggi.tutti > 0"
                    data-card-riepilogo="fornitori"
                    role="group"
                    aria-label="Filtri rapidi fornitori"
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

                <!-- RIGA 3: ricerca, categorie, condomini, «Filtri», conteggio e ordine -->
                <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                    <!-- La selezione (decisioni 944 e 946): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                    <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="fornitori.length" @tutti="tutti" @nessuno="nessuno">
                        <AzioniInBloccoFornitori
                            :scelte="scelte"
                            :categorie="categorie"
                            :url-excel="esporta.urlSceltiExcel.value"
                            :url-csv="esporta.urlSceltiCsv.value"
                            :in-corso="azioneInCorso"
                            @categoria="categoriaInBlocco"
                            @stampa="esporta.apriStampa('scelte')"
                        />
                    </BarraSceltaElenco>
                    <div v-else class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <div class="flex w-full items-center gap-2 sm:max-w-[290px] sm:flex-1">
                                <CasellaTuttiElenco :scelti="scelti.length" :righe="fornitori.length" @tutti="tutti" @nessuno="nessuno" />
                                <div class="relative min-w-0 flex-1">
                                    <Search
                                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <input
                                        v-model="ricerca"
                                        type="text"
                                        autocomplete="off"
                                        data-campo="cerca-fornitori"
                                        placeholder="Cerca per ragione sociale…"
                                        aria-label="Filtra fornitori per ragione sociale"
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

                            <!-- «Tutte le categorie» -->
                            <Popover v-model:open="filtroCategorieAperto">
                                <PopoverTrigger as-child>
                                    <button
                                        type="button"
                                        data-filtro-categorie
                                        aria-label="Filtra per categoria"
                                        :aria-expanded="filtroCategorieAperto ? 'true' : 'false'"
                                        class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-[190px]"
                                        :class="filtroCategorieAperto ? 'border-foreground' : 'border-border hover:border-border/80'"
                                    >
                                        <span
                                            class="min-w-0 truncate"
                                            :class="categorieScelte.length > 0 ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'"
                                        >
                                            {{ etichettaCategorie }}
                                        </span>
                                        <ChevronDown
                                            class="size-3.5 shrink-0 text-muted-foreground transition-transform duration-150"
                                            :class="filtroCategorieAperto ? 'rotate-180' : ''"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </PopoverTrigger>
                                <PopoverContent align="start" class="w-72 p-0">
                                    <div class="border-b border-border p-2">
                                        <input
                                            v-model="ricercaCategorie"
                                            type="text"
                                            autocomplete="off"
                                            placeholder="Cerca categoria…"
                                            aria-label="Cerca categoria nel filtro"
                                            class="h-8 w-full rounded-md border border-border bg-card px-2.5 text-xs text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        />
                                    </div>
                                    <div class="max-h-56 overflow-y-auto p-1">
                                        <p v-if="categorieFiltrate.length === 0" class="px-2.5 py-3 text-center text-xs text-muted-foreground">
                                            Nessuna categoria trovata.
                                        </p>
                                        <button
                                            v-for="categoria in categorieFiltrate"
                                            :key="categoria.id"
                                            type="button"
                                            :data-opzione-categoria="categoria.id"
                                            class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                                            @click="alternaCategoria(String(categoria.id))"
                                        >
                                            <span
                                                class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
                                                :class="
                                                    categorieScelte.includes(String(categoria.id))
                                                        ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                                        : 'border-border bg-card'
                                                "
                                            >
                                                <Check v-if="categorieScelte.includes(String(categoria.id))" class="size-3" aria-hidden="true" />
                                            </span>
                                            <span class="truncate text-foreground">{{ categoria.name }}</span>
                                        </button>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border px-2.5 py-1.5 text-xs text-muted-foreground">
                                        <span class="tabular-nums">{{ categorie.length }} categorie</span>
                                        <button
                                            v-if="categorieScelte.length > 0"
                                            type="button"
                                            class="cursor-pointer font-medium text-foreground hover:underline"
                                            @click="pulisciCategorie"
                                        >
                                            Pulisci
                                        </button>
                                    </div>
                                </PopoverContent>
                            </Popover>

                            <!-- «Tutti i condomini»: il numero accanto è quanti fornitori hanno fatture lì -->
                            <Popover v-model:open="filtroCondominiAperto">
                                <PopoverTrigger as-child>
                                    <button
                                        type="button"
                                        data-filtro-condomini
                                        aria-label="Filtra per condominio"
                                        :aria-expanded="filtroCondominiAperto ? 'true' : 'false'"
                                        class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-[190px]"
                                        :class="filtroCondominiAperto ? 'border-foreground' : 'border-border hover:border-border/80'"
                                    >
                                        <span
                                            class="min-w-0 truncate"
                                            :class="condominiScelti.length > 0 ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'"
                                        >
                                            {{ etichettaCondomini }}
                                        </span>
                                        <ChevronDown
                                            class="size-3.5 shrink-0 text-muted-foreground transition-transform duration-150"
                                            :class="filtroCondominiAperto ? 'rotate-180' : ''"
                                            aria-hidden="true"
                                        />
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
                                            :data-opzione-condominio="opzione.value"
                                            class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                                            @click="alternaCondominio(opzione.value)"
                                        >
                                            <span
                                                class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
                                                :class="
                                                    condominiScelti.includes(opzione.value)
                                                        ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                                        : 'border-border bg-card'
                                                "
                                            >
                                                <Check v-if="condominiScelti.includes(opzione.value)" class="size-3" aria-hidden="true" />
                                            </span>
                                            <span class="min-w-0 flex-1 truncate text-foreground">{{ opzione.label }}</span>
                                            <span
                                                class="shrink-0 tabular-nums text-muted-foreground"
                                            >
                                                {{ fornitoriNelCondominio(opzione.value) }}
                                            </span>
                                        </button>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border px-2.5 py-1.5 text-xs text-muted-foreground">
                                        <span>Il numero: fornitori con fatture lì</span>
                                        <button
                                            v-if="condominiScelti.length > 0"
                                            type="button"
                                            class="cursor-pointer font-medium text-foreground hover:underline"
                                            @click="pulisciCondomini"
                                        >
                                            Pulisci
                                        </button>
                                    </div>
                                </PopoverContent>
                            </Popover>

                            <MenuFiltriAGruppi
                                :gruppi="gruppiFiltri"
                                :model-value="vociScelte"
                                aria-label="Altri filtri dei fornitori"
                                @update:model-value="cambiaFiltri"
                            />
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2.5 sm:flex-nowrap sm:justify-end sm:gap-3">
                            <span data-conteggio-fornitori class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                                {{ etichettaConteggio }}
                            </span>
                            <div class="w-[195px] max-w-full shrink-0">
                                <MenuFiltroSelect
                                    :model-value="ordineCorrente"
                                    :options="opzioniOrdine"
                                    placeholder="Ordina elenco"
                                    aria-label="Ordina elenco fornitori"
                                    :searchable="false"
                                    :clearable="false"
                                    compatto
                                    @update:model-value="cambiaOrdine"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Le etichette dei filtri accesi -->
                    <div v-if="haChip" data-chip-filtri class="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-2">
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
                        <BadgeElenco
                            v-for="id in condominiScelti"
                            :key="`condominio-${id}`"
                            class="border-border bg-muted/60 text-foreground"
                        >
                            <span>{{ nomeCondominio(id) }}</span>
                            <button
                                type="button"
                                class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                                :aria-label="`Togli filtro ${nomeCondominio(id)}`"
                                @click="alternaCondominio(id)"
                            >
                                <X class="size-3" aria-hidden="true" />
                            </button>
                        </BadgeElenco>
                        <BadgeElenco
                            v-for="voce in vociScelte"
                            :key="`filtro-${voce}`"
                            :data-chip-voce="voce"
                            class="border-border bg-muted/60 text-foreground"
                        >
                            <span>{{ etichettaVoce(voce) }}</span>
                            <button
                                type="button"
                                class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                                :aria-label="`Togli filtro ${etichettaVoce(voce)}`"
                                @click="togliVoce(voce)"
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

                <!-- RIGA 4: le card dei fornitori, oppure lo stato vuoto; mentre il server risponde, l'icona del caricamento -->
                <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                    <div v-if="fornitori.length > 0" class="space-y-3">
                        <CardFornitoreStudio
                            v-for="fornitore in fornitori"
                            :key="fornitore.id"
                            :fornitore="fornitore"
                            sceglibile
                            :scelto="scelto(fornitore)"
                            @scegli="alterna"
                            @elimina="chiediEliminazione"
                            @referenti="apriReferenti"
                        />
                    </div>

                    <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <Search v-if="haFiltriAttivi" class="size-5" aria-hidden="true" />
                            <Truck v-else class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-sm font-semibold text-foreground">
                            {{ haFiltriAttivi ? 'Nessun fornitore trovato con questa ricerca' : 'Nessun fornitore ancora registrato' }}
                        </h2>
                        <p v-if="haFiltriAttivi" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            Prova a cambiare la ragione sociale cercata oppure togli i filtri dalla barra qui sopra.
                        </p>
                        <p v-else-if="puoCreare" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            Usa il pulsante «Nuovo fornitore» in alto per registrare il primo fornitore dello studio.
                        </p>
                    </div>
                </ElencoInCaricamento>

                <!-- RIGA 5: paginazione -->
                <BarraPaginazioneElenco
                    :meta="meta"
                    aria-label="Paginazione fornitori"
                    @cambia-pagina="cambiaPagina"
                    @cambia-righe="cambiaRighe"
                />
            </div>
        </div>

        <CassettoReferentiFornitore v-model:open="cassettoReferentiAperto" :fornitore="fornitoreReferenti" />

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="titoloEliminazione"
            description="Il fornitore sparisce dall'elenco con i suoi conti correnti. Si elimina solo un fornitore senza fatture registrate."
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <!-- Con fatture registrate non si elimina (FornitoreController::destroy): la finestra lo dice, senza «Elimina». -->
        <AlertDialog :open="bloccoAperto" @update:open="bloccoAperto = $event">
            <AlertDialogContent data-eliminazione-bloccata>
                <AlertDialogHeader class="text-left">
                    <AlertDialogTitle>Eliminare «{{ fornitoreBloccato?.ragione_sociale }}»?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Non si può: ha {{ fattureBloccate }} {{ fattureBloccate === 1 ? 'fattura registrata' : 'fatture registrate' }}.
                        Per non toccare la contabilità, da «Modifica» mettilo «Cessato».
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <div :class="FILA_PULSANTI">
                    <AlertDialogCancel :class="PULSANTE_CHIARO">
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </AlertDialogCancel>
                </div>
            </AlertDialogContent>
        </AlertDialog>

        <FinestraStampaElenco v-model:open="stampaAperta" :colonne="colonneStampa" v-bind="esporta.finestra.value" />

        <GuidaFornitoriStudio :open="guidaAperta" variante="elenco" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
