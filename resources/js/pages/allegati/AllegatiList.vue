<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina «Allegati» dello studio a card (decisione 940), sul modello dell'archivio dei documenti.
 *
 * - In alto le linguette dello stato, come nei documenti (decisione 971): «Tutti», «Pubblicati», «Da approvare» (parametro
 *   `stato`, una alla volta); a destra «Scarica in ZIP» (tutti, o quelli della ricerca) e la Guida, ultima.
 * - Le card: «Nelle segnalazioni» e «Nelle comunicazioni» (la voce del gruppo «Dove» del menu, scelta da sola) e «Questo
 *   mese» (parametro `card`). Valgono insieme alla linguetta.
 * - La barra: ricerca, «Tutti i condomini», il menu «Filtri» con le date, il conteggio; sotto, le etichette.
 * - La selezione: «Approva» ed «Elimina» se valgono per tutti i scelti, «Scarica in ZIP» per i scelti.
 * - Ogni allegato è una `CardAllegatoStudio`; sotto l'elenco lo spazio degli allegati e la paginazione.
 *
 * Le regole delle card e dei filtri sono nel server (`App\Services\Allegati\CardElencoAllegati`): la pagina manda le
 * scelte e mostra i numeri che riceve. Il collegamento «Modera» dell'Action inbox arriva già tradotto in card ed elemento.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Archive, BookOpen, CircleCheck, HardDrive, Megaphone, Paperclip, Search, Trash2, Wrench } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import LinguetteStatoElenco, { type Linguetta } from '@/components/LinguetteStatoElenco.vue';
import type { GruppoFiltri } from '@/components/MenuFiltriAGruppi.vue';
import CardAllegatoStudio from '@/components/allegati/CardAllegatoStudio.vue';
import BarraFiltriModerazione from '@/components/moderazione/BarraFiltriModerazione.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import CardNumeriElenco, { type CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import GuidaModerazioneStudio from '@/components/moderazione/GuidaModerazioneStudio.vue';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { useElencoModerazione } from '@/composables/useElencoModerazione';
import { formatBytesUnDecimale } from '@/utils/formatBytes';
import { doveDaSola, vociDopoLaCard, type VoceDove } from '@/lib/moderazione/cardDove';
import AppLayout from '@/layouts/AppLayout.vue';
import { rigaSubito, spostaNelConteggio } from '@/lib/rigaSubito';
import type { AllegatiFiltri, AllegatoRigaPagina } from '@/types/allegati';
import type { Flash } from '@/types/flash';

interface PaginatedAllegati {
    data: AllegatoRigaPagina[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

const props = withDefaults(
    defineProps<{
        allegati: PaginatedAllegati;
        filtri: AllegatiFiltri;
        condomini: Array<{ id: number; nome: string }>;
        conteggi_card?: { tutti: number; pubblicati?: number; da_approvare: number; questo_mese: number } | null;
        conteggi_filtri?: Record<string, number> | null;
        spazio?: { byte: number; allegati: number } | null;
        allegati_per_condominio?: Record<string, number> | null;
    }>(),
    {
        conteggi_card: null,
        conteggi_filtri: null,
        spazio: null,
        allegati_per_condominio: null,
    },
);

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const guidaAperta = ref(false);

const scelti = ref<number[]>([]);

const { inCorso, caricamentoVisibile, precarica, filtroMostrato, parametri, vai, vaiAPagina, cambiaRighe } = useElencoModerazione({
    rotta: 'admin.allegati.index',
    filtri: () => props.filtri,
    perPage: () => props.allegati.per_page,
    only: ['allegati', 'filtri', 'flash'],
    primaDiAndare: () => {
        scelti.value = [];
    },
});

const tutti = computed(() => props.conteggi_card?.tutti ?? props.allegati.total);

// ── Le linguette dello stato (decisione 971) ─────────────────────────────────────────────────────────────────────────
// I valori sono quelli del server e dei collegamenti di prima: `pubblicato` e `in_attesa`. Si escludono, quindi niente riga.
// La linguetta e le card si accendono al clic, prima che il server risponda (`filtroMostrato`).
const statoAttivo = computed(() => filtroMostrato('stato') || 'tutti');

const linguette = computed<Linguetta[]>(() => {
    const daApprovare = props.conteggi_card?.da_approvare ?? 0;
    return [
        { chiave: 'tutti', etichetta: 'Tutti', numero: tutti.value },
        { chiave: 'pubblicato', etichetta: 'Pubblicati', numero: props.conteggi_card?.pubblicati ?? 0 },
        { chiave: 'in_attesa', etichetta: 'Da approvare', numero: daApprovare, evidenzia: daApprovare > 0 },
    ];
});

function scegliStato(chiave: string): void {
    vai({ stato: chiave === 'tutti' ? null : chiave });
}

/** Passando sopra una linguetta la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaStato(chiave: string): void {
    precarica({ stato: chiave === 'tutti' ? null : chiave });
}

// ── Le card: dove sono e «Questo mese» ───────────────────────────────────────────────────────────────────────────────
const questoMese = computed(() => filtroMostrato('card') === 'questo_mese');

const card = computed<CardNumero[]>(() => {
    const dove = doveDaSola(filtroMostrato('filtri'));
    return [
        { chiave: 'segnalazioni', etichetta: 'Nelle segnalazioni', icona: Wrench, numero: props.conteggi_filtri?.segnalazioni ?? 0, attiva: dove === 'segnalazioni' },
        { chiave: 'comunicazioni', etichetta: 'Nelle comunicazioni', icona: Megaphone, numero: props.conteggi_filtri?.comunicazioni ?? 0, attiva: dove === 'comunicazioni' },
        { chiave: 'questo_mese', etichetta: 'Questo mese', pallino: 'bg-sky-500', numero: props.conteggi_card?.questo_mese ?? 0, attiva: questoMese.value },
    ];
});

/** Il cambio di un clic su una card: «Questo mese» si accende e si spegne, le altre tolgono o mettono la loro voce. */
function cambioDellaCard(chiave: string): { card: string | null } | { filtri: string[] } {
    if (chiave === 'questo_mese') return { card: questoMese.value ? null : 'questo_mese' };
    return { filtri: vociDopoLaCard(filtroMostrato('filtri'), chiave as VoceDove) };
}

function scegliCard(chiave: string): void {
    vai(cambioDellaCard(chiave));
}

/** Passando sopra una card (o toccandola) si prepara la stessa richiesta che farà il clic. */
function preparaCard(chiave: string): void {
    precarica(cambioDellaCard(chiave));
}

// ── Il menu «Filtri» ─────────────────────────────────────────────────────────────────────────────────────────────────
const gruppiFiltri = computed<GruppoFiltri[]>(() => {
    const n = (voce: string) => props.conteggi_filtri?.[voce] ?? null;
    return [
        {
            chiave: 'dove',
            titolo: 'Dove',
            voci: [
                { valore: 'segnalazioni', etichetta: 'Nelle segnalazioni', numero: n('segnalazioni') },
                { valore: 'comunicazioni', etichetta: 'Nelle comunicazioni', numero: n('comunicazioni') },
            ],
        },
        {
            chiave: 'tipo_file',
            titolo: 'Tipo di file',
            voci: [
                { valore: 'immagini', etichetta: 'Immagini', numero: n('immagini') },
                { valore: 'pdf', etichetta: 'PDF', numero: n('pdf') },
                { valore: 'altri_file', etichetta: 'Altri file', numero: n('altri_file') },
            ],
        },
        {
            chiave: 'chi',
            titolo: 'Caricati da',
            voci: [
                { valore: 'studio', etichetta: 'Lo studio', numero: n('studio') },
                { valore: 'portale', etichetta: 'I condòmini, dal portale', numero: n('portale') },
            ],
        },
        { chiave: 'dimensione', titolo: 'Dimensione', voci: [{ valore: 'pesanti', etichetta: 'Più di 5 MB', numero: n('pesanti') }] },
    ];
});

const elemento = computed(() => {
    if (!props.filtri.elemento) return null;
    const tipo = props.filtri.tipo === 'comunicazioni' ? 'Comunicazione' : 'Segnalazione';
    return `${tipo}: ${props.filtri.elemento_nome || `n. ${props.filtri.elemento}`}`;
});

const haFiltri = computed(
    () =>
        props.filtri.cerca !== '' ||
        statoAttivo.value !== 'tutti' ||
        questoMese.value ||
        props.filtri.filtri.length > 0 ||
        props.filtri.condominio_id !== null ||
        !!props.filtri.elemento ||
        props.filtri.dal !== '' ||
        props.filtri.al !== '',
);

function azzera(): void {
    vai({ cerca: null, stato: null, card: null, filtri: null, condominio_id: null, elemento: null, tipo: null, dal: null, al: null });
}

const conteggio = computed(() => (props.allegati.total === 1 ? '1 allegato' : `${props.allegati.total} allegati`));

// ── Lo ZIP ───────────────────────────────────────────────────────────────────────────────────────────────────────────
const urlZip = computed(() => route('admin.allegati.zip', parametri()));
const urlZipScelti = computed(() => route('admin.allegati.zip', { ids: scelti.value }));

// ── La selezione ─────────────────────────────────────────────────────────────────────────────────────────────────────
const righeScelte = computed(() => props.allegati.data.filter((r) => scelti.value.includes(r.id)));
// Come prima: «Approva» ed «Elimina» ci sono solo se valgono per tutti i scelti.
const approvaScelti = computed(() => righeScelte.value.length > 0 && righeScelte.value.every((r) => r.puo_approvare && r.stato === 'in_attesa'));
const eliminaScelti = computed(() => righeScelte.value.length > 0 && righeScelte.value.every((r) => r.puo_eliminare));

function alternaScelta(riga: AllegatoRigaPagina): void {
    scelti.value = scelti.value.includes(riga.id) ? scelti.value.filter((id) => id !== riga.id) : [...scelti.value, riga.id];
}

// ── Approvazione ed eliminazione ─────────────────────────────────────────────────────────────────────────────────────
// Standard 16: dopo un'azione tornano l'elenco e i numeri, che un'approvazione o un'eliminazione cambiano.
const PROPS_DOPO_AZIONE = ['allegati', 'flash', 'conteggi_card', 'conteggi_filtri', 'spazio', 'allegati_per_condominio', 'allegati_in_attesa', 'inbox_count'];
const azioneInCorso = ref(false);

// La riga approvata cambia subito (`rigaSubito`) ed esce da «Da approvare»; con lei i numeri delle linguette e quello accanto ad
// «Allegati» nel menu in alto. La risposta porta quelli veri.
function approva(riga: AllegatoRigaPagina): void {
    azioneInCorso.value = true;
    router.post(route('admin.allegati.approva', riga.id), {}, {
        ...rigaSubito<AllegatoRigaPagina>({
            prop: 'allegati',
            id: riga.id,
            cambia: () => ({ stato: 'pubblicato', puo_approvare: false }),
            esce: (dopo, pagina) => {
                const stato = (pagina.filtri as AllegatiFiltri | undefined)?.stato;
                return Boolean(stato) && stato !== dopo.stato;
            },
            altro: (prima, dopo, pagina) =>
                prima.stato === 'in_attesa' && dopo.stato === 'pubblicato'
                    ? {
                          conteggi_card: spostaNelConteggio(pagina.conteggi_card, 'da_approvare', 'pubblicati'),
                          ...(typeof pagina.allegati_in_attesa === 'number' ? { allegati_in_attesa: Math.max(0, pagina.allegati_in_attesa - 1) } : {}),
                      }
                    : {},
        }),
        only: PROPS_DOPO_AZIONE,
        onFinish: () => {
            azioneInCorso.value = false;
        },
    });
}

function approvaInBlocco(): void {
    if (!approvaScelti.value) return;
    azioneInCorso.value = true;
    router.post(route('admin.allegati.approva-in-blocco'), { ids: scelti.value }, {
        preserveScroll: true,
        only: PROPS_DOPO_AZIONE,
        onSuccess: () => {
            scelti.value = [];
        },
        onFinish: () => {
            azioneInCorso.value = false;
        },
    });
}

const eliminazione = useConfermaEliminazione<AllegatoRigaPagina>();

function confermaEliminazione(): void {
    eliminazione.conferma((riga) => {
        router.delete(route('admin.allegati.destroy', riga.id), {
            preserveScroll: true,
            only: PROPS_DOPO_AZIONE,
            onSuccess: () => {
                scelti.value = scelti.value.filter((id) => id !== riga.id);
            },
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

const confermaBlocco = ref(false);

function eliminaInBlocco(): void {
    if (!eliminaScelti.value) return;
    azioneInCorso.value = true;
    router.post(route('admin.allegati.elimina-in-blocco'), { ids: scelti.value }, {
        preserveScroll: true,
        only: PROPS_DOPO_AZIONE,
        onSuccess: () => {
            scelti.value = [];
        },
        onFinish: () => {
            azioneInCorso.value = false;
            confermaBlocco.value = false;
        },
    });
}

// ── Lo spazio, sotto l'elenco ────────────────────────────────────────────────────────────────────────────────────────
const spazioAllegati = computed(() => {
    const byte = Number(props.spazio?.byte ?? 0);
    const quanti = Number(props.spazio?.allegati ?? 0);
    if (quanti === 0 || byte <= 0) return null;
    // Sempre un decimale, come lo spazio dell'archivio dei documenti (11/12): «425,2 KB · 106,3 KB».
    return { totale: formatBytesUnDecimale(byte), media: formatBytesUnDecimale(Math.round(byte / quanti)) };
});

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if (flashMessage.value) scrollToTop();
});

watch(flashMessage, (nuovo) => {
    if (nuovo) scrollToTop();
});

defineExpose({ vai, scelti, approva, approvaInBlocco });
</script>

<template>
    <Head title="Allegati" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">Allegati</h1>

                <!-- RIGA 1: le linguette dello stato; a destra Scarica in ZIP e la Guida (ultima). Al telefono le azioni sopra e
                     le linguette sotto, come nei documenti -->
                <div class="flex flex-col-reverse gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <LinguetteStatoElenco :linguette="linguette" :attiva="statoAttivo" aria-label="Stato degli allegati" @scegli="scegliStato" @prepara="preparaStato" />

                    <div class="flex shrink-0 items-center gap-2 sm:justify-end">
                        <a
                            v-if="allegati.total > 0"
                            :href="urlZip"
                            data-azione="scarica-zip"
                            class="inline-flex h-[30px] flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 sm:flex-none"
                        >
                            <Archive class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Scarica in ZIP{{ haFiltri ? ` (${allegati.total})` : '' }}</span>
                        </a>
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

                <!-- RIGA 2: le card, dove sono e «Questo mese» -->
                <CardNumeriElenco v-if="tutti > 0" :card="card" nome="allegati" aria-label="Dove sono e allegati di questo mese" @scegli="scegliCard" @prepara="preparaCard" />

                <!-- RIGA 3: ricerca, condomini, «Filtri», conteggio; sotto le etichette -->
                <BarraFiltriModerazione
                    :in-selezione="scelti.length > 0"
                    :cerca="filtri.cerca"
                    segnaposto-ricerca="Cerca file, elemento o autore…"
                    etichetta-ricerca="Cerca negli allegati"
                    :condomini="condomini"
                    :per-condominio="allegati_per_condominio"
                    :condominio="filtri.condominio_id"
                    :gruppi="gruppiFiltri"
                    :voci="filtri.filtri"
                    titolo-date="Caricati"
                    :dal="filtri.dal"
                    :al="filtri.al"
                    :elemento="elemento"
                    :conteggio="conteggio"
                    :con-card="statoAttivo !== 'tutti' || questoMese"
                    @cerca="vai({ cerca: $event || null })"
                    @condominio="vai({ condominio_id: $event })"
                    @voci="vai({ filtri: $event.length > 0 ? $event : null })"
                    @date="vai({ dal: $event.dal || null, al: $event.al || null })"
                    @togli-elemento="vai({ elemento: null, tipo: null })"
                    @azzera="azzera"
                >
                    <!-- La selezione (decisione 944): la casella accanto alla ricerca; con qualcosa di scelto le azioni al posto dei filtri -->
                    <template #casella>
                        <CasellaTuttiElenco
                            :scelti="scelti.length"
                            :righe="allegati.data.length"
                            @tutti="scelti = allegati.data.map((r) => r.id)"
                            @nessuno="scelti = []"
                        />
                    </template>
                    <template #selezione>
                        <BarraSceltaElenco
                            :scelti="scelti.length"
                            :righe="allegati.data.length"
                            @tutti="scelti = allegati.data.map((r) => r.id)"
                            @nessuno="scelti = []"
                        >
                            <button
                                v-if="approvaScelti"
                                type="button"
                                data-azione-blocco="approva"
                                :disabled="azioneInCorso"
                                class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:opacity-60"
                                @click="approvaInBlocco"
                            >
                                <CircleCheck class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Approva</span>
                            </button>
                            <a
                                :href="urlZipScelti"
                                data-azione-blocco="zip"
                                class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                            >
                                <Archive class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Scarica in ZIP</span>
                            </a>
                            <button
                                v-if="eliminaScelti"
                                type="button"
                                data-azione-blocco="elimina"
                                :disabled="azioneInCorso"
                                class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-destructive/30 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-destructive shadow-2xs transition-colors hover:bg-destructive/10 disabled:opacity-60"
                                @click="confermaBlocco = true"
                            >
                                <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Elimina</span>
                            </button>
                        </BarraSceltaElenco>
                    </template>
                </BarraFiltriModerazione>

                <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 5: le card degli allegati, oppure lo stato vuoto -->
                <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                    <div v-if="allegati.data.length > 0" class="space-y-3">
                        <CardAllegatoStudio
                            v-for="riga in allegati.data"
                            :key="riga.id"
                            :allegato="riga"
                            :scelto="scelti.includes(riga.id)"
                            @scegli="alternaScelta"
                            @approva="approva"
                            @elimina="eliminazione.chiedi"
                        />
                    </div>

                    <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <Search v-if="haFiltri" class="size-5" aria-hidden="true" />
                            <Paperclip v-else class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-sm font-semibold text-foreground">
                            {{ haFiltri ? 'Nessun allegato con questi filtri' : 'Nessun allegato ancora' }}
                        </h2>
                        <p class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            {{
                                haFiltri
                                    ? 'Prova a cambiare la ricerca oppure togli i filtri dalla barra qui sopra.'
                                    : 'Qui arrivano i file caricati nelle segnalazioni e nelle comunicazioni, dallo studio e dal portale.'
                            }}
                        </p>
                    </div>
                </ElencoInCaricamento>

                <!-- RIGA 6: lo spazio e la paginazione -->
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <!-- Come lo spazio dell'archivio dei documenti (11/12): sul telefono centrato sotto la paginazione, un dato per riga, senza icona né «·». -->
                    <div
                        v-if="spazioAllegati"
                        data-spazio-allegati
                        class="flex items-start justify-center gap-2 px-1 text-center text-xs text-muted-foreground sm:justify-start sm:gap-2.5 sm:text-left"
                    >
                        <HardDrive class="mt-px hidden size-3.5 shrink-0 sm:block" aria-hidden="true" />
                        <p class="flex min-w-0 flex-col items-center gap-y-1 sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-2.5">
                            <span class="whitespace-nowrap" data-spazio-voce="totale">
                                Spazio degli allegati
                                <strong class="font-medium text-foreground/90 tabular-nums">{{ spazioAllegati.totale }}</strong>
                            </span>
                            <span class="hidden sm:inline" aria-hidden="true">·</span>
                            <span class="whitespace-nowrap max-sm:first-letter:uppercase" data-spazio-voce="media">
                                dimensione media
                                <strong class="font-medium text-foreground/90 tabular-nums">{{ spazioAllegati.media }}</strong>
                            </span>
                        </p>
                    </div>
                    <div class="sm:ml-auto">
                        <BarraPaginazioneElenco
                            :meta="allegati"
                            aria-label="Paginazione degli allegati"
                            @cambia-pagina="vaiAPagina"
                            @cambia-righe="cambiaRighe"
                        />
                    </div>
                </div>
            </div>
        </div>

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="eliminazione.daEliminare.value ? `Eliminare «${eliminazione.daEliminare.value.nome}»?` : 'Eliminare l’allegato?'"
            description="Il file sparisce dalla segnalazione o dalla comunicazione, anche nel portale. Non si può annullare."
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <ConfirmDialog
            v-model="confermaBlocco"
            :title="scelti.length === 1 ? 'Eliminare l’allegato scelto?' : `Eliminare i ${scelti.length} allegati scelti?`"
            description="I file spariscono dalle segnalazioni e dalle comunicazioni, anche nel portale. Non si può annullare."
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="azioneInCorso"
            data-conferma-blocco
            @confirm="eliminaInBlocco"
        />

        <GuidaModerazioneStudio :open="guidaAperta" variante="allegati" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
