<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le categorie dell'agenda (Coda 936), sul modello di quelle dei documenti.
 *
 * - In alto: «‹ Agenda» a sinistra; «Nuova categoria» (con «Crea scadenza in agenda») e «Guida», ultima.
 * - Una riga per categoria, con il suo colore nell'icona. Quelle di serie sono fra le altre, con «Di serie»: se ne cambia solo il colore.
 * - Il nome e «N in arrivo» aprono l'agenda su quella categoria, nei prossimi 60 giorni: il numero è quello dell'elenco che si apre.
 * - Arrivano tutte insieme: la ricerca e l'ordine li fa la pagina, senza chiedere al server.
 * - «Elimina» su una che ha degli eventi, anche passati, chiede dove metterli (`FinestraEliminaCategoriaEvento`).
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { BookOpen, CalendarDays, ChevronLeft, Ellipsis, FilePenLine, Palette, Plus, Search, Trash2, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import FinestraCategoriaEvento from '@/components/eventi/FinestraCategoriaEvento.vue';
import FinestraEliminaCategoriaEvento from '@/components/eventi/FinestraEliminaCategoriaEvento.vue';
import GuidaAgendaStudio from '@/components/eventi/GuidaAgendaStudio.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';
import type { BreadcrumbItem } from '@/types';
import type { CategoriaEventoConNumeri } from '@/types/categorie-eventi';
import type { Flash } from '@/types/flash';

const props = defineProps<{ categorie: CategoriaEventoConNumeri[] }>();

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { hasPermission, generateRoute } = usePermission();

// Gli stessi permessi del server (`CategoriaEventoPolicy`).
const puoCreare = computed(() => hasPermission([Permission.CREATE_EVENTS]));
const puoModificare = computed(() => hasPermission([Permission.EDIT_EVENTS]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_EVENTS]));

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const RICARICO = ['categorie', 'flash', 'errors'];

// ── La ricerca e l'ordine ────────────────────────────────────────────────────────────────────────────────────────────
const ricerca = ref('');
const ordine = ref('nome');
const ORDINI: OpzioneFiltroSelect[] = [
    { value: 'nome', label: 'Nome (A–Z)' },
    { value: 'nome-inverso', label: 'Nome (Z–A)' },
    { value: 'arrivo', label: 'Più in arrivo' },
];

const trovate = computed(() => {
    const cercato = ricerca.value.trim().toLowerCase();
    const perNome = (a: CategoriaEventoConNumeri, b: CategoriaEventoConNumeri) => a.name.localeCompare(b.name, 'it');
    const righe = props.categorie.filter((c) => c.name.toLowerCase().includes(cercato)).sort(perNome);
    if (ordine.value === 'nome-inverso') return righe.reverse();
    return ordine.value === 'arrivo' ? righe.sort((a, b) => b.in_arrivo - a.in_arrivo) : righe;
});
const etichettaConteggio = computed(() => (trovate.value.length === 1 ? '1 categoria' : `${trovate.value.length} categorie`));

// ── Una categoria ────────────────────────────────────────────────────────────────────────────────────────────────────
const suoiEventi = (categoria: CategoriaEventoConNumeri): string => route(generateRoute('eventi.index'), { category_id: [categoria.id] });
const inArrivo = (categoria: CategoriaEventoConNumeri): string => (categoria.in_arrivo === 0 ? 'Niente in arrivo' : `${categoria.in_arrivo} in arrivo`);
const conMenu = (categoria: CategoriaEventoConNumeri): boolean => puoModificare.value || (puoEliminare.value && !categoria.di_serie);

// ── Le finestre ──────────────────────────────────────────────────────────────────────────────────────────────────────
const finestraAperta = ref(false);
const daModificare = ref<CategoriaEventoConNumeri | null>(null);
const daEliminare = ref<number | null>(null);

function apriFinestra(categoria: CategoriaEventoConNumeri | null): void {
    daModificare.value = categoria;
    finestraAperta.value = true;
}

// Il messaggio è in cima alla pagina.
watch(flashMessage, (nuovo) => {
    if (nuovo) window.scrollTo({ top: 0, behavior: 'smooth' });
});

const PULSANTE_PIENO =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
const DI_SERIE = 'inline-flex items-center rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-muted-foreground';
const VOCE = 'flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5';
</script>

<template>
    <Head title="Categorie dell’agenda" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">Categorie dell’agenda</h1>

                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 1: ‹ Agenda a sinistra; Nuova categoria e Guida (ultima) a destra -->
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="route(generateRoute('eventi.index'))"
                        data-azione="torna-agenda"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Agenda</span>
                    </Link>

                    <div class="flex flex-wrap items-center gap-2">
                        <button v-if="puoCreare" type="button" data-azione="nuova-categoria" :class="[PULSANTE_PIENO, 'px-3']" @click="apriFinestra(null)">
                            <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Nuova categoria</span>
                        </button>
                        <button type="button" data-azione="guida" :class="[PULSANTE_PIENO, 'px-2.5']" @click="guidaAperta = true">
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
                            @click="ricerca = ''"
                        >
                            <X class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="flex items-center justify-between gap-3 sm:justify-end">
                        <span data-conteggio-categorie class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">{{ etichettaConteggio }}</span>
                        <div class="w-[160px] max-w-full shrink-0">
                            <MenuFiltroSelect v-model="ordine" :options="ORDINI" :searchable="false" :clearable="false" compatto aria-label="Ordina le categorie" />
                        </div>
                    </div>
                </div>

                <!-- RIGA 3: le categorie -->
                <div v-if="trovate.length > 0" class="space-y-2.5">
                    <article
                        v-for="categoria in trovate"
                        :key="categoria.id"
                        :data-categoria-card="categoria.id"
                        class="flex items-center gap-3 rounded-xl border border-border bg-card px-4 py-3.5 shadow-2xs sm:gap-4 md:px-5"
                    >
                        <span
                            data-colore-categoria
                            class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg sm:size-10"
                            :class="coloreDellaCategoria(categoria).sfondo"
                            aria-hidden="true"
                        >
                            <CalendarDays class="size-[18px]" />
                        </span>

                        <div class="min-w-0 flex-1">
                            <Link
                                :href="suoiEventi(categoria)"
                                data-nome-categoria
                                class="text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                            >
                                {{ categoria.name }}
                            </Link>
                            <p v-if="categoria.description" class="mt-0.5 text-[13px] leading-snug break-words text-muted-foreground">{{ categoria.description }}</p>
                            <p class="mt-1.5 flex items-center gap-2 text-xs text-muted-foreground tabular-nums sm:hidden">
                                {{ inArrivo(categoria) }}
                                <span v-if="categoria.di_serie" :class="DI_SERIE">Di serie</span>
                            </p>
                        </div>

                        <span v-if="categoria.di_serie" class="hidden shrink-0 sm:flex"><span data-di-serie :class="DI_SERIE">Di serie</span></span>

                        <span class="hidden w-[104px] shrink-0 items-center justify-end sm:flex" data-in-arrivo title="Nei prossimi 60 giorni">
                            <Link
                                v-if="categoria.in_arrivo > 0"
                                :href="suoiEventi(categoria)"
                                class="inline-flex items-center rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-foreground/90 tabular-nums underline-offset-2 hover:underline"
                            >
                                {{ inArrivo(categoria) }}
                            </Link>
                            <span v-else class="text-xs whitespace-nowrap text-muted-foreground">{{ inArrivo(categoria) }}</span>
                        </span>

                        <DropdownMenu v-if="conMenu(categoria)">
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
                                <DropdownMenuItem v-if="puoModificare" data-azione-menu="modifica" :class="VOCE" @click="apriFinestra(categoria)">
                                    <component :is="categoria.di_serie ? Palette : FilePenLine" class="shrink-0" />
                                    <span>{{ categoria.di_serie ? 'Cambia colore' : 'Modifica' }}</span>
                                </DropdownMenuItem>
                                <template v-if="puoEliminare && !categoria.di_serie">
                                    <DropdownMenuSeparator v-if="puoModificare" class="my-1" />
                                    <DropdownMenuItem data-azione-menu="elimina" :class="[VOCE, 'text-destructive focus:text-destructive']" @click="daEliminare = categoria.id">
                                        <Trash2 class="shrink-0" />
                                        <span>Elimina</span>
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <!-- Chi può solo eliminare non ha il menu su quelle di serie: il posto resta, e i numeri stanno in colonna. -->
                        <span v-else-if="puoEliminare" class="w-8 shrink-0" aria-hidden="true" />
                    </article>
                </div>

                <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                    <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                        <Search class="size-5" aria-hidden="true" />
                    </div>
                    <h2 class="text-sm font-semibold text-foreground">Nessuna categoria con questo nome</h2>
                    <p class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">Prova a cambiare il nome cercato.</p>
                </div>
            </div>
        </div>

        <FinestraCategoriaEvento v-model:open="finestraAperta" :categorie="categorie" :categoria="daModificare" :ricarica="RICARICO" />
        <FinestraEliminaCategoriaEvento :categoria-id="daEliminare" :categorie="categorie" :ricarica="RICARICO" @chiudi="daEliminare = null" />
        <GuidaAgendaStudio v-model:open="guidaAperta" variante="categorie" />
    </AppLayout>
</template>
