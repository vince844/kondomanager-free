<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'archivio dei documenti dello studio a card (decisioni 927 e 933), sul modello degli elenchi di anagrafiche e fornitori.
 *
 * - Le linguette dello stato, come in comunicazioni e segnalazioni (decisione 965): «Tutti», «Pubblicati», «Non
 *   pubblicati» e, dopo una riga, «Da approvare» (parametro `stato`, una alla volta). «Da approvare» sta a parte perché un
 *   documento da approvare è anche pubblicato o no.
 * - Le card: le tre categorie con più documenti (filtrano con `category_id`, come il menu «Tutte le categorie») e «Questo
 *   mese» (parametro `card`). Valgono insieme alla linguetta. Le categorie sono sempre tre (decisione 1451): se meno di tre
 *   hanno documenti, le altre card sono le categorie che seguono, con «0» e senza clic.
 * - La barra: ricerca per nome, «Tutte le categorie», «Tutti i condomini», il menu «Filtri», il conteggio e l'ordine
 *   (di serie «Più recenti prima»).
 * - Ogni documento è una `CardDocumentoStudio`; dal suo menu si approva o si toglie l'approvazione, si sposta in un'altra
 *   categoria («Sposta in», decisione 1356: resta solo in quella) e si elimina.
 * - Con la casella di ogni card si scelgono più documenti: la riga dei filtri diventa la barra delle azioni in blocco
 *   (decisione 946): «Approva», «Aggiungi una categoria», «Sposta in» (decisione 1357), «Scarica ZIP», «Elimina».
 * - Sotto l'elenco: lo spazio dell'archivio, le versioni di prima e la dimensione media.
 *
 * Le regole delle card e dei filtri sono nel server (`App\Services\Documenti\CardElencoDocumenti`): la pagina manda le
 * scelte e mostra i numeri che riceve.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, ChevronDown, FolderOpen, HardDrive, Search, Tags, UploadCloud, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import MenuFiltriAGruppi, { type GruppoFiltri } from '@/components/MenuFiltriAGruppi.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import AzioniInBloccoDocumenti from '@/components/documenti/AzioniInBloccoDocumenti.vue';
import CardDocumentoStudio from '@/components/documenti/CardDocumentoStudio.vue';
import GuidaDocumentiStudio from '@/components/documenti/GuidaDocumentiStudio.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { usePermission } from '@/composables/permissions';
import { useCondomini } from '@/composables/useCondomini';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { formatBytesUnDecimale } from '@/utils/formatBytes';
import { useSceltaElenco } from '@/composables/useSceltaElenco';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { rigaSubito, spostaNelConteggio } from '@/lib/rigaSubito';
import type { Documento, Stats } from '@/types/documenti';
import type { Flash } from '@/types/flash';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

type ChiaveStato = 'tutti' | 'pubblicati' | 'non_pubblicati' | 'da_approvare';

interface ConteggiCard {
    tutti: number;
    pubblicati: number;
    non_pubblicati: number;
    da_approvare: number;
    questo_mese: number;
}

type Elenco = Array<string | number | boolean> | string | number | null | undefined;

interface FiltriServer {
    name?: string | null;
    stato?: string | null;
    category_id?: Elenco;
    condominio_id?: Elenco;
    card?: string | null;
    filtri?: Elenco;
    is_published?: Elenco;
}

const props = withDefaults(
    defineProps<{
        documenti: Documento[];
        meta: MetaPaginazioneElenco;
        stats?: Stats | null;
        filters?: FiltriServer;
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        categorie?: Array<{ id: number; name: string }>;
        conteggi_card?: ConteggiCard | null;
        conteggi_filtri?: Record<string, number> | null;
        documenti_per_condominio?: Record<string, number> | null;
        documenti_per_categoria?: Record<string, number> | null;
    }>(),
    {
        stats: null,
        filters: () => ({}),
        sort: null,
        direction: null,
        categorie: () => [],
        conteggi_card: null,
        conteggi_filtri: null,
        documenti_per_condominio: null,
        documenti_per_categoria: null,
    },
);

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { hasPermission, generateRoute } = usePermission();
const puoCaricare = computed(() => hasPermission([Permission.CREATE_ARCHIVE_DOCUMENTS]));

// Filtri, pagine e ordinamento chiedono al server solo l'elenco e i suoi numeri: il resto della pagina non cambia (12/12/2026).
const SOLO_ELENCO = [
    'documenti', 'meta', 'filters', 'sort', 'direction',
    'stats', 'conteggi_card', 'conteggi_filtri', 'documenti_per_categoria', 'documenti_per_condominio',
];
const { inCorso, caricamentoVisibile, vai, filtra, suPaginazione, filtroMostrato, precaricaFiltro } = useTabellaServer(
    () => route(generateRoute('documenti.index')),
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

// ── Le linguette dello stato (decisione 965) ─────────────────────────────────────────────────────────────────────
const statoAttivo = computed<ChiaveStato>(() => {
    // La linguetta si accende al clic, prima che il server risponda.
    const st = filtroMostrato('stato', props.filters?.stato ?? null);
    return st === 'pubblicati' || st === 'non_pubblicati' || st === 'da_approvare' ? st : 'tutti';
});

const conteggi = computed<ConteggiCard>(() => ({
    tutti: props.conteggi_card?.tutti ?? props.meta?.total ?? props.documenti.length,
    pubblicati: props.conteggi_card?.pubblicati ?? 0,
    non_pubblicati: props.conteggi_card?.non_pubblicati ?? 0,
    da_approvare: props.conteggi_card?.da_approvare ?? 0,
    questo_mese: props.conteggi_card?.questo_mese ?? 0,
}));

// ⚠️ «Da approvare» ha una riga prima: gli altri tre si escludono fra loro, un documento da approvare è anche pubblicato o no.
const schedeStato = computed(() => [
    { chiave: 'tutti' as const, etichetta: 'Tutti', numero: conteggi.value.tutti, evidenzia: false, separata: false },
    { chiave: 'pubblicati' as const, etichetta: 'Pubblicati', numero: conteggi.value.pubblicati, evidenzia: false, separata: false },
    { chiave: 'non_pubblicati' as const, etichetta: 'Non pubblicati', numero: conteggi.value.non_pubblicati, evidenzia: false, separata: false },
    {
        chiave: 'da_approvare' as const,
        etichetta: 'Da approvare',
        numero: conteggi.value.da_approvare,
        evidenzia: conteggi.value.da_approvare > 0,
        separata: true,
    },
]);

function scegliStato(chiave: ChiaveStato): void {
    if (chiave === statoAttivo.value) return;
    filtra({ stato: chiave === 'tutti' ? null : chiave });
}

/** Passando sopra una linguetta la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaStato(chiave: ChiaveStato): void {
    if (chiave === statoAttivo.value) return;
    precaricaFiltro({ stato: chiave === 'tutti' ? null : chiave });
}

// ── Le card: le categorie con più documenti e «Questo mese» ─────────────────────────────────────────────────────────
// Le categorie vengono dai numeri che il server manda già per il menu: le tre con più documenti, a pari numero per nome.
// Un clic su una categoria la sceglie da sola nel menu «Tutte le categorie»; un secondo clic la toglie.
// Sempre tre (decisione 1451): dopo quelle con documenti, fino a tre, le categorie senza documenti nell'ordine in cui le manda il server, con «0»
// e senza clic (filtrerebbero un elenco vuoto); una scelta dal menu resta cliccabile, per toglierla. Con meno di tre categorie, quante sono.
const questoMeseAttivo = computed(() => filtroMostrato('card', props.filters?.card ?? null) === 'questo_mese');

const categoriePrincipali = computed(() => {
    const tutte = props.categorie.map((c) => ({ id: String(c.id), nome: c.name, numero: documentiNellaCategoria(c.id) }));
    const conDocumenti = tutte.filter((c) => c.numero > 0).sort((a, b) => b.numero - a.numero || a.nome.localeCompare(b.nome, 'it'));

    return [...conDocumenti, ...tutte.filter((c) => c.numero === 0)].slice(0, 3);
});

const cardRiepilogo = computed(() => [
    ...categoriePrincipali.value.map((c) => {
        const attiva = categorieScelte.value.length === 1 && categorieScelte.value[0] === c.id;

        return { chiave: `categoria-${c.id}`, categoria: c.id as string | null, etichetta: c.nome, numero: c.numero, attiva, senzaClic: c.numero === 0 && !attiva };
    }),
    { chiave: 'questo_mese', categoria: null, etichetta: 'Questo mese', numero: conteggi.value.questo_mese, attiva: questoMeseAttivo.value, senzaClic: false },
]);

// Le colonne seguono quante card ci sono: senza buchi a destra quando le categorie con documenti sono meno di tre.
const COLONNE_CARD: Record<number, string> = { 1: 'grid-cols-1', 2: 'grid-cols-2', 3: 'grid-cols-2 sm:grid-cols-3', 4: 'grid-cols-2 sm:grid-cols-4' };

function scegliCard(card: { categoria: string | null; attiva: boolean }): void {
    if (card.categoria === null) {
        filtra({ card: card.attiva ? null : 'questo_mese' });
        return;
    }
    if (card.attiva) {
        pulisciCategorie();
        return;
    }
    categorieScelte.value = [card.categoria];
    filtra({ category_id: [card.categoria] });
}

/** Passando sopra una card (o toccandola) si prepara la stessa richiesta che farà il clic; una card senza clic non prepara niente. */
function preparaCard(card: { categoria: string | null; attiva: boolean; senzaClic: boolean }): void {
    if (card.senzaClic) return;
    if (card.categoria === null) {
        precaricaFiltro({ card: card.attiva ? null : 'questo_mese' });
        return;
    }
    if (card.attiva) {
        if (categorieScelte.value.length > 0) precaricaFiltro({ category_id: null });
        return;
    }
    precaricaFiltro({ category_id: [card.categoria] });
}

// ── Ricerca per nome ─────────────────────────────────────────────────────────────────────────────────────────────
// Il server rimanda il nome cercato anche quando arriva da un collegamento con `?search=` (la moderazione nella
// dashboard): la casella lo mostra, invece di presentare vuota una pagina filtrata.
const ricerca = ref(typeof props.filters?.name === 'string' ? props.filters.name : '');
const ultimaRicercaInviata = ref(ricerca.value.trim());

watchDebounced(
    ricerca,
    (nuovo) => {
        const pulito = nuovo.trim();
        if (pulito === ultimaRicercaInviata.value) return;
        ultimaRicercaInviata.value = pulito;
        filtra({ name: pulito || null });
    },
    { debounce: 300 },
);

function azzeraRicerca(): void {
    ricerca.value = '';
    if (ultimaRicercaInviata.value !== '') {
        ultimaRicercaInviata.value = '';
        filtra({ name: null });
    }
}

// ── «Tutte le categorie» ─────────────────────────────────────────────────────────────────────────────────────────
// ⚠️ Il parametro resta `category_id`: è quello che il nome di una categoria usa per aprire qui l'archivio filtrato.
const categorieScelte = ref<string[]>(comeElenco(props.filters?.category_id));
const filtroCategorieAperto = ref(false);
const ricercaCategorie = ref('');

watch(filtroCategorieAperto, (aperto) => {
    if (aperto) ricercaCategorie.value = '';
});

const categorieFiltrate = computed(() => {
    const q = ricercaCategorie.value.trim().toLowerCase();
    return q ? props.categorie.filter((c) => c.name.toLowerCase().includes(q)) : props.categorie;
});

function documentiNellaCategoria(id: number | string): number {
    return Number(props.documenti_per_categoria?.[String(id)] ?? 0);
}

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
    filtra({ category_id: prossime.length > 0 ? prossime : null });
}

function pulisciCategorie(): void {
    if (categorieScelte.value.length === 0) return;
    categorieScelte.value = [];
    filtroCategorieAperto.value = false;
    filtra({ category_id: null });
}

// ── «Tutti i condomini» ──────────────────────────────────────────────────────────────────────────────────────────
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

function documentiNelCondominio(id: string): number {
    return Number(props.documenti_per_condominio?.[id] ?? 0);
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

// ── Il menu «Filtri»: le voci che non sono già una linguetta o una card ─────────────────────────────────────────────────────────
const vociScelte = ref<string[]>(comeElenco(props.filters?.filtri));

const gruppiFiltri = computed<GruppoFiltri[]>(() => {
    const n = (voce: string) => props.conteggi_filtri?.[voce] ?? null;
    return [
        { chiave: 'destinatari', titolo: 'Destinatari', voci: [{ valore: 'per_persone', etichetta: 'Per persone scelte', numero: n('per_persone') }] },
    ];
});

function etichettaVoce(valore: string): string {
    for (const gruppo of gruppiFiltri.value) {
        const voce = gruppo.voci.find((v) => v.valore === valore);
        if (voce) return voce.etichetta;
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

const haFiltriAttivi = computed(
    () =>
        haChip.value ||
        ricerca.value.trim() !== '' ||
        statoAttivo.value !== 'tutti' ||
        questoMeseAttivo.value ||
        comeElenco(props.filters?.is_published).length > 0,
);

// ⚠️ Toglie tutto ciò che filtra, compreso `is_published` di un segnalibro dell'elenco di prima, e lascia le righe per
// pagina e l'ordine: `vai` li riprende dalla pagina.
function azzeraTuttiIFiltri(): void {
    ricerca.value = '';
    ultimaRicercaInviata.value = '';
    categorieScelte.value = [];
    condominiScelti.value = [];
    vociScelte.value = [];
    filtra({ name: null, stato: null, category_id: null, condominio_id: null, filtri: null, card: null, is_published: null });
}

const opzioniOrdine: OpzioneFiltroSelect[] = [
    { value: 'created_at:desc', label: 'Più recenti prima' },
    { value: 'created_at:asc', label: 'Meno recenti prima' },
    { value: 'name:asc', label: 'Nome (A–Z)' },
    { value: 'name:desc', label: 'Nome (Z–A)' },
];

const ordineCorrente = computed(() => {
    const colonna = props.sort === 'name' ? 'name' : 'created_at';
    const verso = props.direction === 'asc' || props.direction === 'desc' ? props.direction : colonna === 'name' ? 'asc' : 'desc';
    return `${colonna}:${verso}`;
});

function cambiaOrdine(valore: string | null): void {
    const [colonna, verso] = (valore ?? 'created_at:desc').split(':');
    vai({ sort: colonna || 'created_at', direction: verso === 'asc' ? 'asc' : 'desc', page: 1 });
}

function cambiaPagina(pagina: number): void {
    suPaginazione(pagina, props.meta.per_page, props.meta.per_page);
}

function cambiaRighe(righe: number): void {
    suPaginazione(1, righe, props.meta.per_page);
}

const etichettaConteggio = computed(() => {
    const totale = props.meta?.total ?? props.documenti.length;
    return totale === 1 ? '1 documento' : `${totale} documenti`;
});

// ── Lo spazio, sotto l'elenco ────────────────────────────────────────────────────────────────────────────────────
const spazio = computed(() => {
    const totale = Number(props.stats?.total_storage_bytes ?? 0);
    const versioni = Number(props.stats?.versioni_bytes ?? 0);
    const media = Number(props.stats?.average_size_bytes ?? 0);
    if (conteggi.value.tutti === 0 || totale + versioni <= 0) return null;
    return {
        // Sempre un decimale, perché i numeri della riga si leggano uguali (11/12): «425,2 KB · 106,3 KB».
        totale: formatBytesUnDecimale(totale + versioni),
        versioni: versioni > 0 ? formatBytesUnDecimale(versioni) : null,
        media: media > 0 ? formatBytesUnDecimale(Math.round(media)) : null,
    };
});

// ── Approvazione ed eliminazione ─────────────────────────────────────────────────────────────────────────────────
// ⚠️ Il ricaricamento chiede anche `flash`: senza, l'esito («approvato», «tolta l'approvazione») non compariva mai. E i
// numeri per categoria, che fanno le card: una categoria data in blocco o un'eliminazione li cambiano.
// Con i numeri del menu dei condomini: un'eliminazione in blocco li cambia (12/12/2026).
const RICARICO = ['documenti', 'meta', 'stats', 'conteggi_card', 'conteggi_filtri', 'documenti_per_categoria', 'documenti_per_condominio', 'flash'];

// La riga cambia subito (`rigaSubito`), come fa il server: approvato vuol dire pubblicato. Esce dalla linguetta che non la
// mostrerebbe più, e i numeri delle linguette cambiano con lei; gli altri arrivano con la risposta.
const ESCE_DALLA_LINGUETTA: Record<string, (documento: Documento) => boolean> = {
    pubblicati: (documento) => !documento.is_published,
    non_pubblicati: (documento) => Boolean(documento.is_published),
    da_approvare: (documento) => Boolean(documento.is_approved),
};

function alternaApprovazione(documento: Documento): void {
    router.put(
        route(generateRoute('documenti.toggle-approval'), { documento: documento.id }),
        {},
        {
            ...rigaSubito<Documento>({
                prop: 'documenti',
                id: documento.id,
                cambia: (riga) => ({ is_approved: !riga.is_approved, is_published: !riga.is_approved }),
                esce: (dopo, pagina) => {
                    const stato = (pagina.filters as FiltriServer | undefined)?.stato;
                    return typeof stato === 'string' && (ESCE_DALLA_LINGUETTA[stato]?.(dopo) ?? false);
                },
                // I numeri delle linguette: «Pubblicati» o «Non pubblicati», e a parte «Da approvare».
                altro: (prima, dopo, pagina) => ({
                    conteggi_card: spostaNelConteggio(
                        spostaNelConteggio(pagina.conteggi_card, prima.is_published ? 'pubblicati' : 'non_pubblicati', dopo.is_published ? 'pubblicati' : 'non_pubblicati'),
                        prima.is_approved ? null : 'da_approvare',
                        dopo.is_approved ? null : 'da_approvare',
                    ),
                }),
            }),
            only: RICARICO,
            invalidateCacheTags: [TAG_CACHE_ELENCO],
        },
    );
}

// «Sposta in» del menu della card (decisione 1356): il documento resta solo nella categoria scelta. Cambia subito, ed esce
// dall'elenco se la ricerca è su altre categorie; i numeri per categoria (card e menu) seguono, gli altri con la risposta.
function spostaInCategoria(documento: Documento, categoriaId: number): void {
    const nuova = props.categorie.find((c) => c.id === categoriaId);
    if (!nuova) return;
    router.post(
        route(generateRoute('documenti.sposta-in-blocco')),
        { ids: [documento.id], categoria_id: categoriaId },
        {
            ...rigaSubito<Documento>({
                prop: 'documenti',
                id: documento.id,
                cambia: () => ({ categorie: [{ ...nuova }] as unknown as Documento['categorie'] }),
                esce: (_dopo, pagina) => {
                    const filtro = (pagina.filters as FiltriServer | undefined)?.category_id;
                    const scelte = Array.isArray(filtro) ? filtro.map(String) : typeof filtro === 'string' && filtro !== '' ? [filtro] : [];
                    return scelte.length > 0 && !scelte.includes(String(categoriaId));
                },
                altro: (prima, _dopo, pagina) => {
                    const numeri = { ...((pagina.documenti_per_categoria as Record<string, number> | null | undefined) ?? {}) };
                    for (const c of prima.categorie ?? []) {
                        const chiave = String(c.id);
                        if (typeof numeri[chiave] === 'number') numeri[chiave] = Math.max(0, numeri[chiave] - 1);
                    }
                    numeri[String(categoriaId)] = (numeri[String(categoriaId)] ?? 0) + 1;
                    return { documenti_per_categoria: numeri };
                },
            }),
            only: RICARICO,
            invalidateCacheTags: [TAG_CACHE_ELENCO],
        },
    );
}

const eliminazione = useConfermaEliminazione<Documento>();

const titoloEliminazione = computed(() =>
    eliminazione.daEliminare.value ? `Eliminare «${eliminazione.daEliminare.value.name}»?` : 'Eliminare il documento?',
);

function confermaEliminazione(): void {
    eliminazione.conferma((documento) => {
        router.delete(route(generateRoute('documenti.destroy'), { documento: documento.id }), {
            preserveScroll: true,
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

// ── Le azioni in blocco (decisione 946) ──────────────────────────────────────────────────────────────────────────────
// Ricaricano come l'approvazione della card, e buttano la cache dei precaricamenti dell'elenco.
const TAG_CACHE_ELENCO = 'documenti-elenco';
const { scelti, scelte, inCorso: azioneInCorso, scelto, alterna, tutti, nessuno, invia } = useSceltaElenco(() => props.documenti);
const confermaEliminaAperta = ref(false);

function approvaInBlocco(): void {
    invia(route(generateRoute('documenti.approva-in-blocco')), {}, {
        only: RICARICO,
        tag: TAG_CACHE_ELENCO,
        ottimista: { prop: 'documenti', cambia: () => ({ is_approved: true, is_published: true }) },
    });
}

function categoriaInBlocco(categoriaId: number): void {
    invia(route(generateRoute('documenti.categoria-in-blocco')), { categoria_id: categoriaId }, { only: RICARICO, tag: TAG_CACHE_ELENCO });
}

// «Sposta in» per gli scelti (decisione 1357): come dal menu della card, restano solo nella categoria scelta.
function spostaInBlocco(categoriaId: number): void {
    const nuova = props.categorie.find((c) => c.id === categoriaId);
    if (!nuova) return;
    invia(route(generateRoute('documenti.sposta-in-blocco')), { categoria_id: categoriaId }, {
        only: RICARICO,
        tag: TAG_CACHE_ELENCO,
        ottimista: { prop: 'documenti', cambia: () => ({ categorie: [{ ...nuova }] as unknown as Documento['categorie'] }) },
    });
}

function eliminaInBlocco(): void {
    invia(route(generateRoute('documenti.elimina-in-blocco')), {}, {
        only: RICARICO,
        tag: TAG_CACHE_ELENCO,
        svuota: true,
        allaFine: () => {
            confermaEliminaAperta.value = false;
        },
    });
}

const urlZip = computed(() => route(generateRoute('documenti.zip-in-blocco'), { ids: scelti.value }));
const titoloEliminaInBlocco = computed(() => (scelti.value.length === 1 ? 'Eliminare 1 documento?' : `Eliminare ${scelti.value.length} documenti?`));
const testoEliminaInBlocco = computed(() =>
    scelti.value.length === 1
        ? 'Sparisce dall’archivio e dal portale, con le sue versioni di prima. Non si annulla.'
        : 'Spariscono dall’archivio e dal portale, con le loro versioni di prima. Non si annulla.',
);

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
    <Head :title="trans('documenti.header.list_documents_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">{{ trans('documenti.header.list_documents_title') }}</h1>

                <!-- RIGA 1: le linguette dello stato; a destra Carica documento, Categorie, Guida (ultima). Al telefono le azioni
                     sopra e le linguette sotto, come nelle comunicazioni -->
                <div class="flex flex-col-reverse gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <nav
                        v-sfuma-ai-bordi
                        data-nav-stati
                        aria-label="Stato dei documenti"
                        class="flex w-full items-center gap-0.5 overflow-x-auto rounded-[10px] border border-border bg-card p-1 shadow-2xs sm:inline-flex sm:w-auto sm:flex-wrap sm:gap-1"
                    >
                        <template v-for="scheda in schedeStato" :key="scheda.chiave">
                            <span v-if="scheda.separata" data-separatore-stati class="mx-0.5 h-4 w-px shrink-0 bg-border" aria-hidden="true" />
                            <button
                                type="button"
                                :data-stato="scheda.chiave"
                                :aria-pressed="statoAttivo === scheda.chiave ? 'true' : 'false'"
                                class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1.5 rounded-[7px] px-2 text-[13px] whitespace-nowrap transition-colors sm:px-2.5"
                                :class="
                                    statoAttivo === scheda.chiave
                                        ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                        : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-slate-400 dark:hover:text-slate-100'
                                "
                                @click="scegliStato(scheda.chiave)"
                                @pointerenter="preparaStato(scheda.chiave)"
                                @focus="preparaStato(scheda.chiave)"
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
                        </template>
                    </nav>

                    <div class="flex shrink-0 items-center gap-2 sm:justify-end">
                        <Link
                            v-if="puoCaricare"
                            :href="route(generateRoute('documenti.create'))"
                            data-azione="carica-documento"
                            class="inline-flex h-[30px] flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:flex-none dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        >
                            <UploadCloud class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Carica documento</span>
                        </Link>
                        <Link
                            :href="route(generateRoute('categorie.index'))"
                            data-azione="categorie"
                            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        >
                            <Tags class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Categorie</span>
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

                <!-- RIGA 2: le card, le categorie con più documenti e «Questo mese» -->
                <div
                    v-if="conteggi.tutti > 0"
                    data-card-riepilogo="documenti"
                    role="group"
                    aria-label="Categorie e documenti di questo mese"
                    class="grid gap-2.5 sm:gap-3"
                    :class="COLONNE_CARD[cardRiepilogo.length]"
                >
                    <button
                        v-for="(card, i) in cardRiepilogo"
                        :key="card.chiave"
                        type="button"
                        :data-card-filtro="card.chiave"
                        :aria-pressed="card.attiva ? 'true' : 'false'"
                        :disabled="card.senzaClic"
                        class="flex min-w-0 cursor-pointer items-start justify-between gap-2 rounded-xl border bg-card px-3.5 py-2.5 text-left shadow-2xs transition-all hover:bg-muted/35 disabled:cursor-default disabled:hover:bg-card sm:px-4 sm:py-3"
                        :class="[
                            card.attiva ? 'border-foreground ring-1 ring-foreground' : 'border-border',
                            cardRiepilogo.length === 3 && i === 2 ? 'col-span-2 sm:col-span-1' : '',
                        ]"
                        @click="scegliCard(card)"
                        @pointerenter="preparaCard(card)"
                        @focus="preparaCard(card)"
                    >
                        <div class="min-w-0">
                            <div class="flex min-w-0 items-center gap-1.5 text-xs leading-snug font-medium text-muted-foreground">
                                <Tags v-if="card.categoria !== null" class="size-3 shrink-0" aria-hidden="true" />
                                <span v-else class="size-2 shrink-0 rounded-full bg-sky-500" aria-hidden="true" />
                                <span class="truncate">{{ card.etichetta }}</span>
                            </div>
                            <div
                                class="mt-1 text-xl font-bold tracking-tight tabular-nums sm:text-2xl"
                                :class="card.numero === 0 ? 'text-muted-foreground' : 'text-foreground'"
                            >
                                {{ card.numero }}
                            </div>
                        </div>
                        <span
                            v-if="card.attiva"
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
                    <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="documenti.length" @tutti="tutti" @nessuno="nessuno">
                        <AzioniInBloccoDocumenti
                            :scelte="scelte"
                            :categorie="categorie"
                            :url-zip="urlZip"
                            :in-corso="azioneInCorso"
                            @approva="approvaInBlocco"
                            @categoria="categoriaInBlocco"
                            @sposta="spostaInBlocco"
                            @elimina="confermaEliminaAperta = true"
                        />
                    </BarraSceltaElenco>
                    <div v-else class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <div class="flex w-full items-center gap-2 sm:max-w-[290px] sm:flex-1">
                                <CasellaTuttiElenco :scelti="scelti.length" :righe="documenti.length" @tutti="tutti" @nessuno="nessuno" />
                                <div class="relative min-w-0 flex-1">
                                    <Search
                                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <input
                                        v-model="ricerca"
                                        type="text"
                                        autocomplete="off"
                                        data-campo="cerca-documenti"
                                        placeholder="Cerca documento…"
                                        aria-label="Cerca documento per nome"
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

                            <!-- «Tutte le categorie»: il numero accanto è quanti documenti dell'archivio ci stanno -->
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
                                            <span class="min-w-0 flex-1 truncate text-foreground">{{ categoria.name }}</span>
                                            <span
                                                class="shrink-0 tabular-nums text-muted-foreground"
                                            >
                                                {{ documentiNellaCategoria(categoria.id) }}
                                            </span>
                                        </button>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border px-2.5 py-1.5 text-xs text-muted-foreground">
                                        <span class="tabular-nums">{{ categorie.length }} {{ categorie.length === 1 ? 'categoria' : 'categorie' }}</span>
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

                            <!-- «Tutti i condomini»: il numero accanto è quanti documenti dell'archivio ha quel condominio -->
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
                                                {{ documentiNelCondominio(opzione.value) }}
                                            </span>
                                        </button>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border px-2.5 py-1.5 text-xs text-muted-foreground">
                                        <span>Il numero: documenti di quel condominio</span>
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
                                aria-label="Altri filtri dei documenti"
                                @update:model-value="cambiaFiltri"
                            />
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2.5 sm:flex-nowrap sm:justify-end sm:gap-3">
                            <span data-conteggio-documenti class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                                {{ etichettaConteggio }}
                            </span>
                            <div class="w-[195px] max-w-full shrink-0">
                                <MenuFiltroSelect
                                    :model-value="ordineCorrente"
                                    :options="opzioniOrdine"
                                    placeholder="Ordina elenco"
                                    aria-label="Ordina elenco documenti"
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

                <!-- RIGA 4: le card dei documenti, oppure lo stato vuoto -->
                <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                    <div v-if="documenti.length > 0" class="space-y-3">
                        <CardDocumentoStudio
                            v-for="documento in documenti"
                            :key="documento.id"
                            :documento="documento"
                            sceglibile
                            :scelto="scelto(documento)"
                            :categorie="categorie"
                            @scegli="alterna"
                            @elimina="eliminazione.chiedi"
                            @approvazione="alternaApprovazione"
                            @sposta="spostaInCategoria"
                        />
                    </div>

                    <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <Search v-if="haFiltriAttivi" class="size-5" aria-hidden="true" />
                            <FolderOpen v-else class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-sm font-semibold text-foreground">
                            {{ haFiltriAttivi ? 'Nessun documento trovato con questa ricerca' : 'Nessun documento ancora nell’archivio' }}
                        </h2>
                        <p v-if="haFiltriAttivi" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            Prova a cambiare il nome cercato oppure togli i filtri dalla barra qui sopra.
                        </p>
                        <p v-else-if="puoCaricare" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            Usa il pulsante «Carica documento» in alto per mettere il primo documento nell’archivio dello studio.
                        </p>
                    </div>
                </ElencoInCaricamento>

                <!-- RIGA 5: lo spazio dell'archivio e la paginazione -->
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <!--
                        Sul telefono sotto la paginazione, centrati come lei: un dato per riga, senza icona e senza «·», ognuno con la
                        maiuscola perché comincia la riga (scelta di Vincenzo, 11/12). Da sm in su a sinistra, con l'icona, su una riga con i «·».
                        Etichetta e numero non si separano mai.
                    -->
                    <div
                        v-if="spazio"
                        data-spazio-archivio
                        class="flex items-start justify-center gap-2 px-1 text-center text-xs text-muted-foreground sm:justify-start sm:gap-2.5 sm:text-left"
                    >
                        <HardDrive class="mt-px hidden size-3.5 shrink-0 sm:block" aria-hidden="true" />
                        <p class="flex min-w-0 flex-col items-center gap-y-1 sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-2.5">
                            <span class="whitespace-nowrap" data-spazio-voce="totale">
                                Spazio dell’archivio
                                <strong class="font-medium text-foreground/90 tabular-nums">{{ spazio.totale }}</strong>
                            </span>
                            <template v-if="spazio.versioni">
                                <span class="hidden sm:inline" aria-hidden="true">·</span>
                                <span class="whitespace-nowrap max-sm:first-letter:uppercase" data-spazio-voce="versioni">
                                    di cui versioni di prima
                                    <strong class="font-medium text-foreground/90 tabular-nums">{{ spazio.versioni }}</strong>
                                </span>
                            </template>
                            <template v-if="spazio.media">
                                <span class="hidden sm:inline" aria-hidden="true">·</span>
                                <span class="whitespace-nowrap max-sm:first-letter:uppercase" data-spazio-voce="media">
                                    dimensione media
                                    <strong class="font-medium text-foreground/90 tabular-nums">{{ spazio.media }}</strong>
                                </span>
                            </template>
                        </p>
                    </div>
                    <div class="sm:ml-auto">
                        <BarraPaginazioneElenco
                            :meta="meta"
                            aria-label="Paginazione documenti"
                            @cambia-pagina="cambiaPagina"
                            @cambia-righe="cambiaRighe"
                        />
                    </div>
                </div>
            </div>
        </div>

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="titoloEliminazione"
            description="Il documento sparisce dall’archivio e dal portale, con le sue versioni di prima. Non si può annullare."
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <ConfirmDialog
            v-model="confermaEliminaAperta"
            :title="titoloEliminaInBlocco"
            :description="testoEliminaInBlocco"
            :confirm-text="`Elimina ${scelti.length}`"
            cancel-text="Annulla"
            variant="destructive"
            :loading="azioneInCorso"
            @confirm="eliminaInBlocco"
        />

        <GuidaDocumentiStudio :open="guidaAperta" variante="elenco" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
