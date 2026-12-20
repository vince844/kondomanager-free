<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Building2, CalendarPlus, FileSpreadsheet, FileText, Plus, Printer, Search, Send, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import CardCondominioStudio from '@/components/buildings/CardCondominioStudio.vue';
import CassettoPersoneCondominio from '@/components/buildings/CassettoPersoneCondominio.vue';
import DialogCondominioDemo from '@/components/buildings/DialogCondominioDemo.vue';
import FinestraStampaElenco from '@/components/esporta/FinestraStampaElenco.vue';
import MenuEsporta from '@/components/esporta/MenuEsporta.vue';
import SuggerimentoDellIconaSola from '@/components/SuggerimentoDellIconaSola.vue';
import GuidaCondominiStudio from '@/components/buildings/GuidaCondominiStudio.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import { usePermission } from '@/composables/permissions';
import { useEsportaElenco } from '@/composables/useEsportaElenco';
import { CLASSE_AZIONE_BLOCCO, useSceltaElenco } from '@/composables/useSceltaElenco';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { colonneCondomini, type RigaDellaPagina } from '@/lib/esporta/colonneDegliElenchi';
import { PULSANTE_NERO } from '@/lib/gestionale/esercizi/graficaNuova';
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';

type ChiaveCardCondomini = 'tutti' | 'esercizio_da_chiudere' | 'senza_unita' | 'senza_codice_fiscale';

interface ConteggiCardCondomini {
    tutti: number;
    esercizio_da_chiudere: number;
    senza_unita: number;
    senza_codice_fiscale: number;
}

interface FiltriServer {
    nome?: string | null;
    filtro?: string | null;
}

const props = withDefaults(
    defineProps<{
        buildings: Building[];
        meta: MetaPaginazioneElenco;
        filters?: FiltriServer;
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        condominioDemo?: { id: number; nome: string } | null;
        conteggi_card?: ConteggiCardCondomini | null;
        /** «Apri gli esercizi» (1.13.0-beta.2, tappa 4b): quanti condomini hanno l'esercizio in corso già finito, e dove si apre la pagina. Null se nessuno. */
        aperturaInBlocco?: { quanti: number; href: string } | null;
    }>(),
    {
        filters: () => ({}),
        sort: null,
        direction: null,
        condominioDemo: null,
        conteggi_card: null,
        aperturaInBlocco: null,
    },
);

const page = usePage<{
    flash?: { message?: Flash };
    filters?: FiltriServer;
    sort?: string | null;
    direction?: 'asc' | 'desc' | null;
    condominioDemo?: { id: number; nome: string } | null;
}>();

const flashMessage = computed(() => page.props.flash?.message);
const demoAttivo = computed(() => props.condominioDemo ?? page.props.condominioDemo ?? null);
const { hasPermission, generateRoute } = usePermission();
const puoCreare = computed(() => hasPermission([Permission.CREATE_CONDOMINI]));

// Filtri, pagine e ordinamento chiedono al server solo l'elenco e i numeri delle card: il resto della pagina non cambia (12/12/2026).
const SOLO_ELENCO = ['buildings', 'meta', 'filters', 'sort', 'direction', 'conteggi_card'];
const { inCorso, caricamentoVisibile, vai, filtra, suPaginazione, filtroMostrato, precaricaFiltro } = useTabellaServer(() => route('condomini.index'), {
    only: SOLO_ELENCO,
});

const cardAttiva = computed<ChiaveCardCondomini>(() => {
    // La card si accende al clic, prima che il server risponda.
    const raw = filtroMostrato('filtro', page.props.filters?.filtro ?? props.filters?.filtro ?? null);
    if (raw === 'esercizio_da_chiudere' || raw === 'senza_unita' || raw === 'senza_codice_fiscale') {
        return raw;
    }
    return 'tutti';
});

const conteggi = computed<ConteggiCardCondomini>(() => ({
    tutti: props.conteggi_card?.tutti ?? props.meta?.total ?? props.buildings.length,
    esercizio_da_chiudere: props.conteggi_card?.esercizio_da_chiudere ?? 0,
    senza_unita: props.conteggi_card?.senza_unita ?? 0,
    senza_codice_fiscale: props.conteggi_card?.senza_codice_fiscale ?? 0,
}));

const cardRiepilogo = computed<
    Array<{ chiave: ChiaveCardCondomini; etichetta: string; pallino: string; numero: number; predefinita?: boolean }>
>(() => [
    { chiave: 'tutti', etichetta: 'Tutti', pallino: 'bg-foreground', numero: conteggi.value.tutti, predefinita: true },
    { chiave: 'esercizio_da_chiudere', etichetta: 'Esercizio da chiudere', pallino: 'bg-amber-500', numero: conteggi.value.esercizio_da_chiudere },
    { chiave: 'senza_unita', etichetta: 'Senza unità', pallino: 'bg-sky-500', numero: conteggi.value.senza_unita },
    { chiave: 'senza_codice_fiscale', etichetta: 'Senza codice fiscale', pallino: 'bg-rose-500', numero: conteggi.value.senza_codice_fiscale },
]);

/** La card che un clic accende: la stessa card accesa, o «Tutti», tornano a «Tutti». */
function cardDopo(chiave: ChiaveCardCondomini): ChiaveCardCondomini {
    return chiave === 'tutti' || cardAttiva.value === chiave ? 'tutti' : chiave;
}

// Il clic passa da `useTabellaServer` come gli altri filtri: tiene ricerca, righe per pagina e ordinamento, torna a pagina 1, e la richiesta è la
// stessa che si prepara passando sopra la card.
function scegliCard(chiave: ChiaveCardCondomini): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    filtra({ filtro: prossima === 'tutti' ? null : prossima });
}

/** Passando sopra una card (o toccandola) la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaCard(chiave: ChiaveCardCondomini): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    precaricaFiltro({ filtro: prossima === 'tutti' ? null : prossima });
}

const breadcrumbs: never[] = [];
const guidaAperta = ref(false);
const cassettoPersoneAperto = ref(false);
const condominioPersone = ref<Building | null>(null);

function leggiFiltroNome(): string {
    const daProp = props.filters?.nome;
    if (typeof daProp === 'string') {
        return daProp;
    }
    const daPagina = page.props.filters?.nome;
    return typeof daPagina === 'string' ? daPagina : '';
}

const ricerca = ref(leggiFiltroNome());
const ultimoFiltroInviato = ref(ricerca.value.trim());

watchDebounced(
    ricerca,
    (nuovo) => {
        const pulito = nuovo.trim();
        if (pulito === ultimoFiltroInviato.value) {
            return;
        }
        ultimoFiltroInviato.value = pulito;
        filtra({ nome: pulito || null });
    },
    { debounce: 300 },
);

function azzeraRicerca(): void {
    ricerca.value = '';
    if (ultimoFiltroInviato.value !== '') {
        ultimoFiltroInviato.value = '';
        filtra({ nome: null });
    }
}

const opzioniOrdine = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'nome:asc', label: 'Nome (A–Z)' },
    { value: 'nome:desc', label: 'Nome (Z–A)' },
    { value: 'indirizzo:asc', label: 'Indirizzo (A–Z)' },
    { value: 'indirizzo:desc', label: 'Indirizzo (Z–A)' },
]);

const ordineCorrente = computed<string>(() => {
    const col = props.sort ?? page.props.sort ?? 'nome';
    const dir = props.direction ?? page.props.direction ?? 'asc';
    const candidato = `${col}:${dir}`;
    return opzioniOrdine.value.some((o) => o.value === candidato) ? candidato : 'nome:asc';
});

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

function apriPersone(building: Building): void {
    condominioPersone.value = building;
    cassettoPersoneAperto.value = true;
}

const haRicercaAttiva = computed(
    () => Boolean(props.filters?.nome || page.props.filters?.nome) || ricerca.value.trim() !== '',
);
const haFiltroCard = computed(() => cardAttiva.value !== 'tutti');

const etichettaConteggio = computed(() => {
    const totale = props.meta?.total ?? props.buildings.length;
    return totale === 1 ? '1 condominio' : `${totale} condomini`;
});

// ── Le azioni in blocco (decisione 946) ──────────────────────────────────────────────────────────────────────────────
// Per i condomini solo azioni che non cambiano niente: una comunicazione già indirizzata e il CSV. «Elimina» in blocco non
// c'è (decisione 941 (3)): un condominio porta con sé la contabilità.
const { scelti, scelto, alterna, tutti, nessuno } = useSceltaElenco(() => props.buildings);
const puoScrivere = computed(() => hasPermission([Permission.CREATE_COMUNICAZIONI]));
const urlScrivi = computed(() => route(generateRoute('comunicazioni.create'), { condomini: scelti.value }));
// «Esporta» e «Stampa» (decisione 1466): tutto l'elenco con i filtri di ora, o le righe scelte.
const esporta = useEsportaElenco({
    elenco: 'condomini',
    rottaElenco: 'condomini.esporta-elenco',
    rottaScelte: 'condomini.esporta-in-blocco',
    filtri: () => props.filters,
    ordine: () => ({ sort: props.sort, direction: props.direction }),
    totale: () => props.meta?.total ?? props.buildings.length,
    scelti: () => scelti.value,
    righe: () => props.buildings as unknown as RigaDellaPagina[],
});
const { finestraAperta: stampaAperta } = esporta;
const colonneStampa = colonneCondomini();

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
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
    <Head :title="trans('condomini.header.list_buildings_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">{{ trans('condomini.header.list_buildings_title') }}</h1>

                <!-- RIGA 1: Azioni (Nuovo condominio, Apri gli esercizi, Condominio di esempio, Guida nera per ultima) -->
                <!-- Sotto i 640 pixel (decisione 1482): il pulsante principale, poi i pulsanti corti, poi «Esporta» e «Guida» con la sola icona
                     (`max-sm:order-*`); i pulsanti lunghi vanno sotto, a tutta larghezza. Dal computer l'ordine e i pulsanti sono quelli di prima. -->
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2 max-sm:[&>[data-azione=condominio-demo]]:order-5 max-sm:[&>[data-azione=condominio-demo]]:basis-full">
                    <MenuEsporta
                        :conteggio="esporta.conteggio.value"
                        :url-excel="esporta.urlExcel.value"
                        :url-csv="esporta.urlCsv.value"
                        riga-excel="I codici fiscali restano come sono"
                        @stampa="esporta.apriStampa('elenco')"
                    />

                    <Link
                        v-if="puoCreare"
                        :href="route('condomini.create')"
                        data-azione="nuovo-condominio"
                        class="inline-flex h-[30px] cursor-pointer max-sm:order-1 max-sm:flex-1 items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:w-auto dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('condomini.actions.new_building') }}</span>
                    </Link>

                    <!-- «Apri gli esercizi» (1.13.0-beta.2, tappa 4b), accanto a «Nuovo condominio»: solo se almeno un condominio ha l'esercizio in corso già finito.
                         Sul telefono largo come «Nuovo condominio», su una riga sua. -->
                    <Link
                        v-if="aperturaInBlocco"
                        :href="aperturaInBlocco.href"
                        :class="[PULSANTE_NERO, 'w-full sm:w-auto max-sm:order-5']"
                        data-testid="apri-gli-esercizi"
                        :title="aperturaInBlocco.quanti === 1 ? '1 condominio ha l\'esercizio in corso già finito' : `${aperturaInBlocco.quanti} condomini hanno l'esercizio in corso già finito`"
                    >
                        <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Apri gli esercizi</span>
                        <span
                            class="inline-block min-w-5 rounded-md bg-white px-1.5 text-center text-xs leading-[18px] font-semibold text-neutral-950 dark:bg-neutral-950 dark:text-white"
                            data-testid="numero-da-aprire"
                            >{{ aperturaInBlocco.quanti }}</span
                        >
                    </Link>

                    <DialogCondominioDemo v-if="puoCreare" :condominio-demo="demoAttivo" />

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

                <!-- RIGA 2: Le 4 card dei numeri (decisione 923) -->
                <div
                    data-card-riepilogo="condomini"
                    role="group"
                    aria-label="Filtri rapidi condomini"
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

                <!-- RIGA 3: Ricerca per nome (una sola crocetta), conteggio e ordinamento (MenuFiltroSelect) -->
                <div data-card-ricerca class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                    <!-- La selezione (decisioni 944 e 946): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                    <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="buildings.length" @tutti="tutti" @nessuno="nessuno">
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
                    <div v-else class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex w-full items-center gap-2 sm:max-w-[380px] sm:flex-1">
                            <CasellaTuttiElenco :scelti="scelti.length" :righe="buildings.length" @tutti="tutti" @nessuno="nessuno" />
                            <div class="relative min-w-0 flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    v-model="ricerca"
                                    type="text"
                                    autocomplete="off"
                                    data-campo="cerca-condomini"
                                    :placeholder="trans('condomini.table.filter_by_name')"
                                    aria-label="Filtra condomini per nome"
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

                        <div class="flex flex-wrap items-center justify-between gap-2.5 sm:flex-nowrap sm:justify-end sm:gap-3">
                            <span
                                data-conteggio-condomini
                                class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ etichettaConteggio }}
                            </span>

                            <div class="w-[195px] max-w-full shrink-0">
                                <MenuFiltroSelect
                                    :model-value="ordineCorrente"
                                    :options="opzioniOrdine"
                                    placeholder="Ordina elenco"
                                    aria-label="Ordina elenco condomini"
                                    :searchable="false"
                                    :clearable="false"
                                    compatto
                                    @update:model-value="cambiaOrdine"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 3: Card condomini oppure stato vuoto pulito senza pulsanti -->
                <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                    <div v-if="buildings.length > 0" class="space-y-3">
                        <CardCondominioStudio
                            v-for="building in buildings"
                            :key="building.id"
                            :building="building"
                            :is-demo="demoAttivo !== null && demoAttivo.id === building.id"
                            sceglibile
                            :scelto="scelto(building)"
                            @scegli="alterna"
                            @persone="apriPersone"
                        />
                    </div>

                    <div
                        v-else
                        data-stato-vuoto
                        class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs"
                    >
                        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <Search v-if="haRicercaAttiva || haFiltroCard" class="size-5" aria-hidden="true" />
                            <Building2 v-else class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-sm font-semibold text-foreground">
                            {{
                                haRicercaAttiva
                                    ? 'Nessun condominio corrisponde alla ricerca'
                                    : haFiltroCard
                                      ? 'Nessun condominio corrisponde a questo filtro'
                                      : trans('condomini.dialogs.no_buildings_created')
                            }}
                        </h2>
                        <p class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            {{
                                haRicercaAttiva
                                    ? 'Prova a modificare il termine cercato oppure pulisci la casella di ricerca.'
                                    : haFiltroCard
                                      ? 'Tocca «Tutti» per rivedere tutti gli stabili.'
                                      : 'Usa i pulsanti in alto per aggiungere il primo stabile dello studio oppure crea un condominio di esempio già popolato.'
                            }}
                        </p>
                    </div>
                </ElencoInCaricamento>

                <!-- RIGA 4: Paginazione con selettore righe per pagina -->
                <BarraPaginazioneElenco
                    :meta="meta"
                    aria-label="Paginazione condomini"
                    @cambia-pagina="cambiaPagina"
                    @cambia-righe="cambiaRighe"
                />
            </div>
        </div>

        <CassettoPersoneCondominio
            :open="cassettoPersoneAperto"
            :building="condominioPersone"
            @update:open="cassettoPersoneAperto = $event"
        />

        <FinestraStampaElenco v-model:open="stampaAperta" :colonne="colonneStampa" v-bind="esporta.finestra.value" />

        <GuidaCondominiStudio
            :open="guidaAperta"
            variante="elenco"
            @update:open="guidaAperta = $event"
        />
    </AppLayout>
</template>
