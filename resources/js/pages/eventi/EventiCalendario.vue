<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'agenda dello studio come calendario (Coda 1055): l'altra vista di `EventiList`, con gli stessi eventi, le stesse categorie e le stesse azioni.
 *
 * - **In alto:** ‹ Oggi ›, il periodo che si guarda, «Elenco | Calendario», «Nuovo evento», «Categorie» e la Guida (ultima).
 * - **La barra:** la ricerca, le categorie, il conteggio e «Mese | Settimana | Giorno». Il periodo lo dicono le frecce, quindi niente «Qualsiasi data».
 * - **La griglia** (`GrigliaCalendarioAgenda`): un clic su un evento apre la finestrella con ciò che si può fare, uno su un posto vuoto «Nuovo evento» lì.
 *   Un evento scritto a mano si trascina e si allunga (`useSpostaEvento`); le scadenze delle rate e le sedute delle assemblee no: si cambiano da dove nascono.
 * - **Sul telefono** (`MeseAgendaTelefono`): il mese con i pallini e sotto gli eventi del giorno toccato, senza trascinamento.
 *
 * Si apre sul mese. Il server manda il mese intero, e cambiare vista, giorno, ricerca o categorie non gli chiede niente; i mesi vicini si precaricano
 * (`useNavigaCalendario`). Che cosa si guarda è nell'indirizzo (`vista`, `modo`, `giorno`); se si tiene l'elenco o il calendario lo ricorda il server
 * (`App\Services\Eventi\VistaDellAgenda`).
 */
import { computed, defineAsyncComponent, h, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useMediaQuery, watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, ChevronLeft, ChevronRight, Plus, Search, Tags, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import SceltaSegmentata from '@/components/SceltaSegmentata.vue';
import CassettoPersoneRata from '@/components/eventi/CassettoPersoneRata.vue';
import FiltroCategorieEvento from '@/components/eventi/FiltroCategorieEvento.vue';
import FinestraSerieEvento from '@/components/eventi/FinestraSerieEvento.vue';
import GuidaAgendaStudio from '@/components/eventi/GuidaAgendaStudio.vue';
import MeseAgendaTelefono from '@/components/eventi/MeseAgendaTelefono.vue';
import SchedaCalendarioAgenda, { type ContenutoScheda } from '@/components/eventi/SchedaCalendarioAgenda.vue';
import { usePermission } from '@/composables/permissions';
import { useAzioniEvento } from '@/composables/useAzioniEvento';
import { PROPS_DOPO_UN_AZIONE, TAG_CACHE_CALENDARIO, useNavigaCalendario } from '@/composables/useNavigaCalendario';
import { useSpostaEvento } from '@/composables/useSpostaEvento';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    delPeriodo,
    eIlPeriodoDiOggi,
    filtrate,
    giornoVicino,
    momentoNuovo,
    quandoInFrase,
    titoloDelPeriodo,
    visibili,
    type ModoCalendario,
    type Momento,
    type Periodo,
    type RigaDelCalendario,
} from '@/lib/eventi/calendario';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';
import { VISTE_AGENDA } from '@/lib/eventi/visteAgenda';
import { oggiLocale } from '@/lib/giorno';
import type { BreadcrumbItem } from '@/types';
import type { Flash } from '@/types/flash';

type Elenco = Array<string | number> | string | number | null | undefined;

const props = withDefaults(
    defineProps<{
        eventi: RigaDelCalendario[];
        /** I giorni arrivati. Nullo quando la pagina si apre al clic dall'elenco, prima dei suoi eventi. */
        periodo?: Periodo | null;
        modo: ModoCalendario;
        giorno: string;
        filters?: { search?: string | null; title?: string | null; category_id?: Elenco };
        categorie?: Array<{ id: number; name: string }>;
    }>(),
    { periodo: null, filters: () => ({}), categorie: () => [] },
);

// La libreria del calendario pesa: si scarica solo aprendo questa vista, e non sul telefono.
const GrigliaCalendarioAgenda = defineAsyncComponent({
    loader: () => import('@/components/eventi/GrigliaCalendarioAgenda.vue'),
    delay: 0,
    loadingComponent: { render: () => h('div', { class: 'h-[560px] animate-pulse rounded-xl border border-border bg-card shadow-2xs', 'aria-hidden': 'true' }) },
});

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { hasPermission, generateRoute } = usePermission();
const puoCreare = computed(() => hasPermission([Permission.CREATE_EVENTS]));

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const oggi = oggiLocale();

// ── Ricerca e categorie: sulle righe già arrivate, mentre si scrive ──────────────────────────────────────────────────
const comeElenco = (grezzo: Elenco): string[] =>
    (Array.isArray(grezzo) ? grezzo : grezzo === null || grezzo === undefined ? [] : [grezzo]).map(String).filter(Boolean);

const ricerca = ref(String(props.filters?.search ?? props.filters?.title ?? ''));
const categorieScelte = ref<string[]>(comeElenco(props.filters?.category_id));
const nomeCategoria = (id: string) => props.categorie.find((c) => String(c.id) === id)?.name ?? `Categoria #${id}`;

function alternaCategoria(id: string): void {
    categorieScelte.value = categorieScelte.value.includes(id) ? categorieScelte.value.filter((v) => v !== id) : [...categorieScelte.value, id];
}

const eventiMostrati = computed(() => filtrate(props.eventi, ricerca.value, categorieScelte.value));

// ── Il periodo ───────────────────────────────────────────────────────────────────────────────────────────────────────
const MODI = [
    { chiave: 'mese', etichetta: 'Mese' },
    { chiave: 'settimana', etichetta: 'Settimana' },
    { chiave: 'giorno', etichetta: 'Giorno' },
];
const NOMI = { mese: ['Mese prima', 'Mese dopo'], settimana: ['Settimana prima', 'Settimana dopo'], giorno: ['Giorno prima', 'Giorno dopo'] };

const telefono = useMediaQuery('(max-width: 639px)');

const { arrivato, lento, fallito, guarda, riprova, precarica, precaricaVicino, tieniProntiIVicini, scriviIndirizzo } = useNavigaCalendario(
    () => route(generateRoute('eventi.index')),
    () => ({ modo: props.modo, giorno: props.giorno, periodo: props.periodo, filtri: { search: ricerca.value.trim(), category_id: categorieScelte.value } }),
    oggi,
);
tieniProntiIVicini(() => props.eventi);
watchDebounced([() => ricerca.value.trim(), categorieScelte], scriviIndirizzo, { debounce: 300 });

const titolo = computed(() => titoloDelPeriodo(props.modo, props.giorno));
const giaOggi = computed(() => eIlPeriodoDiOggi(props.modo, props.giorno, oggi));

const spostaDi = (verso: 1 | -1) => guarda(props.modo, giornoVicino(props.modo, props.giorno, verso, oggi));
const cambiaModo = (modo: string) => guarda(modo as ModoCalendario, props.giorno);

/** L'elenco è un'altra pagina: la ricerca e le categorie la seguono. */
function apriElenco(): void {
    router.get(route(generateRoute('eventi.index')), {
        vista: 'elenco',
        ...(ricerca.value.trim() ? { search: ricerca.value.trim() } : {}),
        ...(categorieScelte.value.length > 0 ? { category_id: categorieScelte.value } : {}),
    }, { replace: true, preserveScroll: true });
}

// Sul telefono c'è solo il mese: un indirizzo con la settimana o il giorno ci porta.
onMounted(() => {
    if (telefono.value && props.modo !== 'mese') guarda('mese', props.giorno);
    if (flashMessage.value) scrollToTop();
});

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });
watch(flashMessage, (nuovo) => {
    if (nuovo) scrollToTop();
});

// ── Il conteggio e la legenda ────────────────────────────────────────────────────────────────────────────────────────
const contati = computed(() => delPeriodo(eventiMostrati.value, props.modo, props.giorno).length);
const etichettaConteggio = computed(() => {
    if (!arrivato.value) return lento.value ? 'Carico gli eventi…' : '';
    return contati.value === 0 ? 'Nessun evento' : contati.value === 1 ? '1 evento' : `${contati.value} eventi`;
});

const inVista = computed(() => visibili(eventiMostrati.value, props.modo, props.giorno));

/** Le categorie che si vedono in questo momento, in ordine di nome: un colore senza eventi non serve a leggere la pagina. */
const legenda = computed(() => {
    const viste = new Map<string, string>();
    for (const riga of inVista.value) viste.set(riga.categoria?.name ?? 'Senza categoria', coloreDellaCategoria(riga.categoria).punto);
    return [...viste].map(([nome, punto]) => ({ nome, punto })).sort((a, b) => a.nome.localeCompare(b.nome, 'it'));
});
const qualcunoDaApprovare = computed(() => inVista.value.some((riga) => !riga.is_approved));

// ── La finestrella ───────────────────────────────────────────────────────────────────────────────────────────────────
const contenuto = ref<ContenutoScheda | null>(null);
const ancora = ref<DOMRect | null>(null);
const schedaAperta = ref(false);

function apriScheda(cosa: ContenutoScheda, dove: DOMRect): void {
    contenuto.value = cosa;
    ancora.value = dove;
    schedaAperta.value = true;
}

function chiudiScheda(): void {
    schedaAperta.value = false;
}

// Un altro mese, o un evento che ha cambiato posto: la finestrella indicherebbe il vuoto.
watch(() => [props.modo, props.giorno, props.eventi], chiudiScheda);

// ── Nuovo, modifica, elimina, sposta ─────────────────────────────────────────────────────────────────────────────────
const {
    serie, serieAperta, modifica, alternaApprovazione, eliminazione, elimina, titoloEliminazione, testoEliminazione, pulsanteEliminazione,
    varianteEliminazione, confermaEliminazione, confermaSerie,
    cassettoPersoneAperto, rataDelCassetto, apriPersone,
} = useAzioniEvento(PROPS_DOPO_UN_AZIONE, TAG_CACHE_CALENDARIO);

const { sposta, serieDaSpostare, domandaAperta, confermaSpostamento, suCambioDomanda } = useSpostaEvento(PROPS_DOPO_UN_AZIONE, TAG_CACHE_CALENDARIO, oggi);

const quandoSiSposta = computed(() => (serieDaSpostare.value ? quandoInFrase(serieDaSpostare.value.momento, oggi) : null));

const giornoToccato = ref<string | null>(null);

/** Con un momento il modulo si apre già sul giorno e sulle ore; il pulsante in alto parte da vuoto, salvo sul telefono dove c'è un giorno toccato. */
function nuovoEvento(momento: Momento | null = null): void {
    const scelto = momento ?? (telefono.value && giornoToccato.value ? momentoNuovo({ allDay: true, start: giornoToccato.value }, 'mese') : null);
    chiudiScheda();
    router.visit(route(generateRoute('eventi.create')), scelto ? { data: { inizio: scelto.inizio, fine: scelto.fine } } : {});
}

const PULSANTE =
    'inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-default disabled:opacity-50 disabled:hover:bg-card dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
const PULSANTE_PIENO =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
</script>

<template>
    <Head :title="trans('eventi.header.list_events_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">Agenda, calendario</h1>

                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 1: il periodo; a destra la vista, Nuovo evento e la Guida (ultima). Al telefono le azioni sopra, come nell'elenco.
                     Alta almeno quanto la riga delle linguette dell'elenco (38 px), così i pulsanti in alto restano allo stesso posto
                     passando da una pagina all'altra -->
                <div class="flex flex-col-reverse gap-3 sm:min-h-[38px] sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="flex shrink-0 items-center gap-1">
                            <button
                                type="button"
                                data-azione="prima"
                                :aria-label="NOMI[modo][0]"
                                :title="NOMI[modo][0]"
                                :class="[PULSANTE, 'w-[30px]']"
                                @pointerenter="precaricaVicino(-1)"
                                @click="spostaDi(-1)"
                            >
                                <ChevronLeft class="size-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                data-azione="oggi"
                                :disabled="giaOggi"
                                :class="[PULSANTE, 'px-2.5']"
                                @pointerenter="precarica(modo, oggi)"
                                @click="guarda(modo, oggi)"
                            >
                                Oggi
                            </button>
                            <button
                                type="button"
                                data-azione="dopo"
                                :aria-label="NOMI[modo][1]"
                                :title="NOMI[modo][1]"
                                :class="[PULSANTE, 'w-[30px]']"
                                @pointerenter="precaricaVicino(1)"
                                @click="spostaDi(1)"
                            >
                                <ChevronRight class="size-4" aria-hidden="true" />
                            </button>
                        </div>
                        <h2 data-periodo aria-live="polite" class="min-w-0 text-base leading-tight font-semibold text-foreground sm:text-lg">{{ titolo }}</h2>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5 sm:justify-end sm:gap-2">
                        <SceltaSegmentata :voci="VISTE_AGENDA" attiva="calendario" aria-label="Come vedere l’agenda" icone-al-telefono @scegli="apriElenco" />
                        <button v-if="puoCreare" type="button" data-azione="nuovo-evento" :class="[PULSANTE_PIENO, 'flex-1 px-2.5 sm:flex-none sm:px-3']" @click="nuovoEvento()">
                            <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Nuovo evento</span>
                        </button>
                        <Link :href="route(generateRoute('eventi.categorie.index'))" data-azione="categorie" aria-label="Categorie" :class="[PULSANTE, 'shrink-0 gap-1.5 px-2 sm:px-2.5']">
                            <Tags class="size-3.5 shrink-0" aria-hidden="true" />
                            <span class="hidden sm:inline">Categorie</span>
                        </Link>
                        <button type="button" data-azione="guida" :class="[PULSANTE_PIENO, 'px-2.5']" @click="guidaAperta = true">
                            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Guida</span>
                        </button>
                    </div>
                </div>

                <!-- RIGA 2: ricerca, categorie, conteggio, mese/settimana/giorno -->
                <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                        <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                            <div class="relative w-full min-w-0 sm:max-w-[290px] sm:flex-1">
                                <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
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
                                    @click="ricerca = ''"
                                >
                                    <X class="size-3.5" aria-hidden="true" />
                                </button>
                            </div>
                            <FiltroCategorieEvento :categorie="categorie" :scelte="categorieScelte" @alterna="alternaCategoria" @pulisci="categorieScelte = []" />
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <span v-if="fallito" data-non-arrivati role="alert" class="inline-flex items-center gap-2 text-xs font-medium whitespace-nowrap text-destructive">
                                Eventi non caricati
                                <button type="button" data-azione="riprova" class="cursor-pointer font-semibold text-foreground underline" @click="riprova">Riprova</button>
                            </span>
                            <span v-else data-conteggio-eventi class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">{{ etichettaConteggio }}</span>
                            <SceltaSegmentata v-if="!telefono" :voci="MODI" :attiva="modo" aria-label="Quanto tempo vedere" @scegli="cambiaModo" />
                        </div>
                    </div>

                    <div v-if="categorieScelte.length > 0" data-chip-filtri class="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-2">
                        <BadgeElenco v-for="id in categorieScelte" :key="id" class="border-border bg-muted/60 text-foreground">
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
                            @click="categorieScelte = []"
                        >
                            Azzera filtri
                        </button>
                    </div>
                </div>

                <!-- RIGA 3: il calendario -->
                <div :aria-busy="!arrivato">
                    <MeseAgendaTelefono
                        v-if="telefono"
                        :eventi="eventiMostrati"
                        :arrivato="arrivato"
                        :giorno="giorno"
                        :oggi="oggi"
                        @modifica="modifica"
                        @elimina="elimina"
                        @approvazione="alternaApprovazione"
                        @persone="apriPersone"
                        @scelto="giornoToccato = $event"
                    />
                    <GrigliaCalendarioAgenda
                        v-else
                        :eventi="eventiMostrati"
                        :modo="modo"
                        :giorno="giorno"
                        :puo-creare="puoCreare"
                        :occupata="schedaAperta"
                        @evento="(riga: RigaDelCalendario, dove: DOMRect) => apriScheda({ riga }, dove)"
                        @nuovo="(momento: Momento, dove: DOMRect) => apriScheda({ nuovo: momento }, dove)"
                        @sposta="sposta"
                        @giorno="(giorno: string) => guarda('giorno', giorno)"
                    />
                </div>

                <!-- RIGA 4: la legenda, solo con ciò che si vede -->
                <ul v-if="legenda.length > 0" data-legenda class="flex flex-wrap items-center gap-x-4 gap-y-1.5 px-1 text-xs text-muted-foreground">
                    <li v-for="voce in legenda" :key="voce.nome" class="inline-flex items-center gap-1.5">
                        <span class="size-2 shrink-0 rounded-full" :class="voce.punto" aria-hidden="true" />
                        <span>{{ voce.nome }}</span>
                    </li>
                    <li v-if="qualcunoDaApprovare && !telefono" data-legenda-da-approvare class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-5 shrink-0 rounded-[4px] border border-dashed border-foreground/60" aria-hidden="true" />
                        <span>Da approvare</span>
                    </li>
                </ul>
            </div>
        </div>

        <SchedaCalendarioAgenda
            v-model:open="schedaAperta"
            :contenuto="contenuto"
            :ancora="ancora"
            :oggi="oggi"
            @modifica="modifica"
            @elimina="elimina"
            @approvazione="alternaApprovazione"
            @persone="apriPersone"
            @nuovo="nuovoEvento"
        />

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

        <FinestraSerieEvento
            :open="domandaAperta"
            :evento="serieDaSpostare?.riga ?? null"
            azione="sposta"
            :quando="quandoSiSposta"
            @update:open="suCambioDomanda"
            @conferma="confermaSpostamento"
        />

        <CassettoPersoneRata :open="cassettoPersoneAperto" :evento="rataDelCassetto" @update:open="cassettoPersoneAperto = $event" />

        <GuidaAgendaStudio :open="guidaAperta" variante="calendario" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
