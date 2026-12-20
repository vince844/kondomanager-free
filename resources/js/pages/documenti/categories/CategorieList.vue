<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le categorie dell'archivio dei documenti a card (decisioni 927 e 933), sul modello dell'archivio.
 *
 * - In alto: «‹ Documenti» a sinistra; «Nuova categoria» (con «Crea documenti archivio»), «Storia» e «Guida», ultima.
 * - La barra: ricerca per nome, il conteggio e l'ordine per nome o descrizione.
 * - Ogni categoria: il nome e «N documenti» aprono l'archivio filtrato su di lei; il menu «…» ha «Modifica» ed
 *   «Elimina», ognuna con il suo permesso, come nel server (`CategoriaDocumentoPolicy`).
 * - «Elimina» su una categoria che qualcosa usa non chiede conferma: apre la finestra che dice chi la usa, perché il
 *   server la rifiuterebbe comunque. «Fatture» la usa il programma: si rinomina, non si elimina.
 * - Da quella finestra chi può modificare i documenti li sposta in un'altra categoria, tutti insieme o ognuno dove serve
 *   (decisione 1356); spostato tutto, la finestra lascia il posto alla conferma dell'eliminazione, con «Tienila».
 *
 * ⚠️ «N documenti» conta solo l'archivio (decisione 933): è l'elenco che il nome apre. Gli allegati delle fatture,
 * delle persone e dei fornitori si contano a parte (`allegati_count`), e la finestra lo dice.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans, transChoice } from 'laravel-vue-i18n';
import { BookOpen, ChevronLeft, Ellipsis, FilePenLine, FolderOpen, Plus, Search, Tags, Trash2, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import FinestraCategoriaBloccata from '@/components/documenti/FinestraCategoriaBloccata.vue';
import FinestraCategoriaDocumento from '@/components/documenti/FinestraCategoriaDocumento.vue';
import GuidaDocumentiStudio from '@/components/documenti/GuidaDocumentiStudio.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Categoria } from '@/types/categorie';
import type { Flash } from '@/types/flash';

const props = withDefaults(
    defineProps<{
        categorie: Categoria[];
        /** Tutte le categorie, per i menu «Sposta in» della finestra che non lascia eliminare (decisione 1356). */
        tutte_le_categorie?: Array<{ id: number; name: string }>;
        meta: MetaPaginazioneElenco;
        filters?: { name?: string | null };
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
    }>(),
    { tutte_le_categorie: () => [], filters: () => ({}), sort: null, direction: null },
);

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { hasPermission, generateRoute } = usePermission();

// Gli stessi permessi del server (`CategoriaDocumentoPolicy`, decisione 933).
const puoCreare = computed(() => hasPermission([Permission.CREATE_ARCHIVE_DOCUMENTS]));
const puoModificare = computed(() => hasPermission([Permission.EDIT_ARCHIVE_DOCUMENTS]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_ARCHIVE_DOCUMENTS]));

const { inCorso, vai, filtra, suPaginazione } = useTabellaServer(() => route(generateRoute('categorie.index')));

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

// ── Ricerca per nome ─────────────────────────────────────────────────────────────────────────────────────────────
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

const cercaAttiva = computed(() => ultimaRicercaInviata.value !== '');

// ── Ordine, conteggio, paginazione ───────────────────────────────────────────────────────────────────────────────
const opzioniOrdine: OpzioneFiltroSelect[] = [
    { value: 'name:asc', label: 'Nome (A–Z)' },
    { value: 'name:desc', label: 'Nome (Z–A)' },
    { value: 'description:asc', label: 'Descrizione (A–Z)' },
    { value: 'description:desc', label: 'Descrizione (Z–A)' },
];

const ordineCorrente = computed(() => {
    const colonna = props.sort === 'description' ? 'description' : 'name';
    const verso = props.direction === 'desc' ? 'desc' : 'asc';
    return `${colonna}:${verso}`;
});

function cambiaOrdine(valore: string | null): void {
    const [colonna, verso] = (valore ?? 'name:asc').split(':');
    vai({ sort: colonna || 'name', direction: verso === 'desc' ? 'desc' : 'asc', page: 1 });
}

function cambiaPagina(pagina: number): void {
    suPaginazione(pagina, props.meta.per_page, props.meta.per_page);
}

function cambiaRighe(righe: number): void {
    suPaginazione(1, righe, props.meta.per_page);
}

const etichettaConteggio = computed(() => {
    const totale = props.meta?.total ?? props.categorie.length;
    return totale === 1 ? '1 categoria' : `${totale} categorie`;
});

// ── Una categoria ────────────────────────────────────────────────────────────────────────────────────────────────
function urlArchivio(categoria: Categoria): string {
    return route(generateRoute('documenti.index'), { category_id: [categoria.id] });
}

function etichettaDocumenti(n: number): string {
    if (n === 0) return 'Nessun documento';
    return n === 1 ? '1 documento' : `${n} documenti`;
}

const conMenu = computed(() => puoModificare.value || puoEliminare.value);

// ── Nuova e Modifica ─────────────────────────────────────────────────────────────────────────────────────────────
const finestraAperta = ref(false);
const daModificare = ref<Categoria | null>(null);

function nuova(): void {
    daModificare.value = null;
    finestraAperta.value = true;
}

function modifica(categoria: Categoria): void {
    daModificare.value = categoria;
    finestraAperta.value = true;
}

// Con «tutte_le_categorie»: una categoria nuova o rinominata va anche nei menu «Sposta in».
const RICARICO = ['categorie', 'tutte_le_categorie', 'meta', 'flash', 'errors'];

// ── Elimina: la conferma, oppure la finestra che dice chi la usa ────────────────────────────────────────────────
const eliminazione = useConfermaEliminazione<Categoria>();
const bloccataAperta = ref(false);
// Dopo uno spostamento la conferma dice che ora nessuno la usa, e «Annulla» diventa «Tienila».
const dopoLoSpostamento = ref(false);

function usata(categoria: Categoria): boolean {
    return (categoria.documenti_count ?? 0) + (categoria.allegati_count ?? 0) > 0;
}

function elimina(categoria: Categoria): void {
    const bloccata = Boolean(categoria.del_programma) || usata(categoria);
    dopoLoSpostamento.value = false;
    eliminazione.chiedi(categoria, !bloccata);
    if (bloccata) bloccataAperta.value = true;
}

// La finestra legge la categoria dall'elenco, così dopo uno spostamento ha già i documenti rimasti.
const bloccata = computed(() => {
    const scelta = eliminazione.daEliminare.value;
    return scelta ? (props.categorie.find((c) => c.id === scelta.id) ?? scelta) : null;
});

function dopoLoSpostamentoRiuscito(): void {
    const ora = bloccata.value;
    if (!ora || usata(ora)) return;
    bloccataAperta.value = false;
    dopoLoSpostamento.value = true;
    eliminazione.chiedi(ora, true);
}

const titoloEliminazione = computed(() =>
    eliminazione.daEliminare.value ? `Eliminare la categoria «${eliminazione.daEliminare.value.name}»?` : 'Eliminare la categoria?',
);

const descrizioneEliminazione = computed(() =>
    dopoLoSpostamento.value
        ? 'Ora nessun documento la usa: sparisce dalle categorie, anche nel portale. Non si può annullare.'
        : 'Nessun documento la usa: sparisce dalle categorie, anche nel portale. Non si può annullare.',
);

function confermaEliminazione(): void {
    eliminazione.conferma((categoria) => {
        router.delete(route(generateRoute('categorie.destroy'), { categoria: categoria.id }), {
            preserveScroll: true,
            preserveState: true,
            only: ['categorie', 'tutte_le_categorie', 'meta', 'flash'],
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if (flashMessage.value) scrollToTop();
});

watch(flashMessage, (nuovo) => {
    if (nuovo) scrollToTop();
});
</script>

<template>
    <Head :title="trans('documenti.header.list_categories_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">{{ trans('documenti.header.list_categories_title') }}</h1>

                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 1: ‹ Documenti a sinistra; Nuova categoria, Storia e Guida (ultima) a destra -->
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="route(generateRoute('documenti.index'))"
                        data-azione="torna-documenti"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Documenti</span>
                    </Link>

                    <div
                        class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                    >
                        <button
                            v-if="puoCreare"
                            type="button"
                            data-azione="nuova-categoria"
                            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            @click="nuova"
                        >
                            <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Nuova categoria</span>
                        </button>

                        <StoriaDellaScheda tipo="documenti" />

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

                <!-- RIGA 2: ricerca, conteggio e ordine -->
                <div
                    data-card-ricerca
                    class="flex flex-col gap-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="relative w-full sm:max-w-[250px]">
                        <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <input
                            v-model="ricerca"
                            type="text"
                            autocomplete="off"
                            data-campo="cerca-categorie"
                            placeholder="Cerca categoria…"
                            aria-label="Cerca categoria per nome"
                            class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        />
                        <button
                            v-if="ricerca"
                            type="button"
                            class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground hover:text-foreground"
                            aria-label="Svuota la ricerca"
                            @click="azzeraRicerca"
                        >
                            <X class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="flex items-center justify-between gap-3 sm:justify-end">
                        <span data-conteggio-categorie class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                            {{ etichettaConteggio }}
                        </span>
                        <div class="w-[195px] max-w-full shrink-0">
                            <MenuFiltroSelect
                                :model-value="ordineCorrente"
                                :options="opzioniOrdine"
                                placeholder="Ordina elenco"
                                aria-label="Ordina le categorie"
                                :searchable="false"
                                :clearable="false"
                                compatto
                                @update:model-value="cambiaOrdine"
                            />
                        </div>
                    </div>
                </div>

                <!-- RIGA 3: le categorie, oppure lo stato vuoto -->
                <div v-if="categorie.length > 0" class="space-y-2.5 transition-opacity" :class="inCorso ? 'pointer-events-none opacity-60' : ''">
                    <article
                        v-for="categoria in categorie"
                        :key="categoria.id"
                        :data-categoria-card="categoria.id"
                        class="rounded-xl border border-border bg-card shadow-2xs"
                    >
                        <div class="flex items-center gap-3 px-4 py-3.5 sm:gap-4 md:px-5">
                            <div
                                class="hidden size-10 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground sm:flex"
                                aria-hidden="true"
                            >
                                <FolderOpen class="size-[18px]" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="urlArchivio(categoria)"
                                    data-nome-categoria
                                    class="text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                                >
                                    {{ categoria.name }}
                                </Link>
                                <p v-if="categoria.description" class="mt-0.5 text-[13px] leading-snug break-words text-muted-foreground">
                                    {{ categoria.description }}
                                </p>
                                <p class="mt-1.5 sm:hidden">
                                    <Link
                                        v-if="categoria.documenti_count > 0"
                                        :href="urlArchivio(categoria)"
                                        class="text-xs font-semibold text-foreground/90 tabular-nums underline-offset-2 hover:underline"
                                    >
                                        {{ etichettaDocumenti(categoria.documenti_count) }}
                                    </Link>
                                    <span v-else class="text-xs text-muted-foreground">{{ etichettaDocumenti(0) }}</span>
                                </p>
                            </div>

                            <span class="hidden shrink-0 sm:inline" data-conteggio-documenti-categoria>
                                <Link
                                    v-if="categoria.documenti_count > 0"
                                    :href="urlArchivio(categoria)"
                                    class="inline-flex items-center rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-foreground/90 tabular-nums underline-offset-2 hover:underline"
                                >
                                    {{ etichettaDocumenti(categoria.documenti_count) }}
                                </Link>
                                <span v-else class="text-xs whitespace-nowrap text-muted-foreground">{{ etichettaDocumenti(0) }}</span>
                            </span>

                            <DropdownMenu v-if="conMenu">
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        data-azione="menu-categoria"
                                        class="size-8 shrink-0 cursor-pointer"
                                        :aria-label="`Azioni per ${categoria.name}`"
                                    >
                                        <Ellipsis class="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="w-[175px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                                    <DropdownMenuItem
                                        v-if="puoModificare"
                                        data-azione-menu="modifica"
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                        @click="modifica(categoria)"
                                    >
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>Modifica</span>
                                    </DropdownMenuItem>
                                    <template v-if="puoEliminare">
                                        <DropdownMenuSeparator v-if="puoModificare" class="my-1" />
                                        <DropdownMenuItem
                                            data-azione-menu="elimina"
                                            class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                            @click="elimina(categoria)"
                                        >
                                            <Trash2 class="size-3.5 shrink-0" />
                                            <span>Elimina</span>
                                        </DropdownMenuItem>
                                    </template>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </article>
                </div>

                <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                    <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                        <Search v-if="cercaAttiva" class="size-5" aria-hidden="true" />
                        <Tags v-else class="size-5" aria-hidden="true" />
                    </div>
                    <h2 class="text-sm font-semibold text-foreground">
                        {{ cercaAttiva ? 'Nessuna categoria con questo nome' : 'Nessuna categoria ancora' }}
                    </h2>
                    <p v-if="cercaAttiva" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">Prova a cambiare il nome cercato.</p>
                    <p v-else-if="puoCreare" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                        Le categorie sono le cartelle dell’archivio: «Nuova categoria» in alto crea la prima.
                    </p>
                </div>

                <!-- RIGA 4: la paginazione -->
                <div class="flex justify-end">
                    <BarraPaginazioneElenco
                        :meta="meta"
                        aria-label="Paginazione categorie"
                        @cambia-pagina="cambiaPagina"
                        @cambia-righe="cambiaRighe"
                    />
                </div>
            </div>
        </div>

        <FinestraCategoriaDocumento v-model:open="finestraAperta" :categoria="daModificare" :ricarica="RICARICO" />

        <!-- La categoria che qualcosa usa, o che usa il programma: non si chiede di decidere ciò che il server rifiuta. -->
        <FinestraCategoriaBloccata
            v-model:open="bloccataAperta"
            :categoria="bloccata"
            :categorie="tutte_le_categorie"
            :puo-spostare="puoModificare"
            @spostati="dopoLoSpostamentoRiuscito"
        />

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="titoloEliminazione"
            :description="descrizioneEliminazione"
            confirm-text="Elimina"
            :cancel-text="dopoLoSpostamento ? 'Tienila' : 'Annulla'"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <GuidaDocumentiStudio v-model:open="guidaAperta" variante="categorie" />
    </AppLayout>
</template>
