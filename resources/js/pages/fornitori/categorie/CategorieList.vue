<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le categorie dei fornitori a card (decisione 947), sul modello delle categorie dell'archivio dei documenti.
 *
 * - In alto: «‹ Fornitori» a sinistra; «Nuova categoria», «Storia» e «Guida», ultima.
 * - La barra: ricerca per nome o descrizione, il conteggio e l'ordine.
 * - Ogni categoria: il nome apre l'elenco dei fornitori filtrato su di lei; «N fornitori» apre una finestrella con i
 *   fornitori, ognuno con il collegamento alla sua scheda; il menu «…» ha «Modifica» ed «Elimina».
 *
 * ⚠️ L'elenco arriva **intero**, e la ricerca e l'ordine sono locali: sono una ventina di righe che nessuno farà crescere
 * di mille, e i fornitori di ogni categoria servono già alla finestrella e al rifiuto dell'eliminazione.
 *
 * I permessi sono quelli del server (`CategoriaFornitorePolicy`, Coda 402): si crea con «Crea» o «Modifica anagrafiche»,
 * si rinomina e si elimina con «Modifica anagrafiche».
 */
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { BookOpen, ChevronLeft, ChevronRight, Ellipsis, FilePenLine, Plus, Search, Tag, Tags, Trash2, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FinestraCategoriaFornitore from '@/components/fornitori/FinestraCategoriaFornitore.vue';
import GuidaSchedaFornitore from '@/components/fornitori/GuidaSchedaFornitore.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { usePermission } from '@/composables/permissions';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Flash } from '@/types/flash';

interface FornitoreDellaCategoria {
    id: number;
    nome: string;
    indirizzo: string | null;
    comune?: string | null;
    url: string;
}

interface CategoriaFornitore {
    id: number;
    name: string;
    description: string | null;
    fornitori_count: number;
    fornitori: FornitoreDellaCategoria[];
}

const props = defineProps<{ categorie: CategoriaFornitore[] }>();

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const { generateRoute, hasPermission } = usePermission();
const puoCreare = computed(() => hasPermission([Permission.CREATE_ANAGRAFICHE, Permission.EDIT_ANAGRAFICHE]));
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));

const guidaAperta = ref(false);

// ── Ricerca e ordine, locali ─────────────────────────────────────────────────────────────────────────────────────
const ricerca = ref('');

const opzioniOrdine: OpzioneFiltroSelect[] = [
    { value: 'name:asc', label: 'Nome (A–Z)' },
    { value: 'name:desc', label: 'Nome (Z–A)' },
    { value: 'description:asc', label: 'Descrizione (A–Z)' },
    { value: 'description:desc', label: 'Descrizione (Z–A)' },
];
const ordine = ref('name:asc');

const elenco = computed(() => {
    const cercato = ricerca.value.trim().toLowerCase();
    // Anche sulla descrizione: chi cerca «caldaia» trova «Termotecnico» se la parola è rimasta solo lì.
    const filtrate = cercato
        ? props.categorie.filter((c) => c.name.toLowerCase().includes(cercato) || (c.description ?? '').toLowerCase().includes(cercato))
        : [...props.categorie];

    const [colonna, verso] = ordine.value.split(':');
    const segno = verso === 'desc' ? -1 : 1;
    const testo = (c: CategoriaFornitore) => (colonna === 'description' ? (c.description ?? '') : c.name);
    return filtrate.sort((a, b) => testo(a).localeCompare(testo(b), 'it', { sensitivity: 'base' }) * segno);
});

// Il numero segue la ricerca: con «idraul» dice «1 categoria», non tutte.
const etichettaConteggio = computed(() => (elenco.value.length === 1 ? '1 categoria' : `${elenco.value.length} categorie`));
const cercaAttiva = computed(() => ricerca.value.trim() !== '');

function etichettaFornitori(n: number): string {
    if (n === 0) return 'Nessun fornitore';
    return n === 1 ? '1 fornitore' : `${n} fornitori`;
}

function urlElenco(categoria: CategoriaFornitore): string {
    return route(generateRoute('fornitori.index'), { categoria_id: [categoria.id] });
}

// ── Nuova e Modifica ─────────────────────────────────────────────────────────────────────────────────────────────
const finestraAperta = ref(false);
const daModificare = ref<CategoriaFornitore | null>(null);

function nuova(): void {
    daModificare.value = null;
    finestraAperta.value = true;
}

function modifica(categoria: CategoriaFornitore): void {
    daModificare.value = categoria;
    finestraAperta.value = true;
}

// ── Eliminazione ─────────────────────────────────────────────────────────────────────────────────────────────────
/**
 * Il ciclo della conferma vive in `useConfermaEliminazione` (prove in `useConfermaEliminazione.test.ts`). La conferma si
 * apre solo se la categoria è libera: se qualcuno la usa si apre l'altra finestra, quella che dice chi, perché il server
 * la rifiuterebbe comunque.
 */
const eliminazione = useConfermaEliminazione<CategoriaFornitore>();

function elimina(categoria: CategoriaFornitore): void {
    eliminazione.chiedi(categoria, categoria.fornitori_count === 0);
}

function eliminaCategoria(): void {
    eliminazione.conferma((categoria) => {
        router.delete(route(generateRoute('categorie-fornitore.destroy'), { categoria: categoria.id }), {
            preserveScroll: true,
            only: ['categorie', 'flash'],
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

const bloccata = computed(() => {
    const c = eliminazione.daEliminare.value;
    return c && c.fornitori_count > 0 ? c : null;
});
</script>

<template>
    <Head title="Categorie dei fornitori" />

    <AppLayout sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">Categorie dei fornitori</h1>

                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 1: ‹ Fornitori a sinistra; Nuova categoria, Storia e Guida (ultima) a destra -->
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="route(generateRoute('fornitori.index'))"
                        prefetch
                        data-azione="torna-fornitori"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Fornitori</span>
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

                        <StoriaDellaScheda tipo="categorie_fornitori" />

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
                    <div class="relative w-full sm:max-w-[280px]">
                        <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <input
                            v-model="ricerca"
                            type="text"
                            autocomplete="off"
                            data-campo="cerca-categorie"
                            placeholder="Cerca categoria o descrizione…"
                            aria-label="Cerca categoria per nome o descrizione"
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
                        <span data-conteggio-categorie class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                            {{ etichettaConteggio }}
                        </span>
                        <div class="w-[175px] max-w-full shrink-0">
                            <MenuFiltroSelect
                                :model-value="ordine"
                                :options="opzioniOrdine"
                                placeholder="Ordina elenco"
                                aria-label="Ordina le categorie"
                                :searchable="false"
                                :clearable="false"
                                compatto
                                @update:model-value="ordine = $event ?? 'name:asc'"
                            />
                        </div>
                    </div>
                </div>

                <!-- RIGA 3: le categorie, oppure lo stato vuoto -->
                <div v-if="elenco.length > 0" class="space-y-2.5">
                    <article
                        v-for="categoria in elenco"
                        :key="categoria.id"
                        :data-categoria-card="categoria.id"
                        class="rounded-xl border border-border bg-card shadow-2xs"
                    >
                        <div class="flex items-center gap-3 px-4 py-3.5 sm:gap-4 md:px-5">
                            <div
                                class="hidden size-10 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground sm:flex"
                                aria-hidden="true"
                            >
                                <Tag class="size-[18px]" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="urlElenco(categoria)"
                                    data-nome-categoria
                                    class="text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                                >
                                    {{ categoria.name }}
                                </Link>
                                <p v-if="categoria.description" class="mt-0.5 text-[13px] leading-snug break-words text-muted-foreground">
                                    {{ categoria.description }}
                                </p>
                            </div>

                            <Popover v-if="categoria.fornitori_count > 0">
                                <PopoverTrigger as-child>
                                    <button
                                        type="button"
                                        data-conteggio-fornitori-categoria
                                        class="inline-flex shrink-0 cursor-pointer items-center rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-foreground/90 tabular-nums transition-colors hover:bg-muted"
                                    >
                                        {{ etichettaFornitori(categoria.fornitori_count) }}
                                    </button>
                                </PopoverTrigger>
                                <PopoverContent align="end" class="w-72 p-0" data-fornitori-della-categoria>
                                    <p class="border-b border-border/70 px-3.5 py-2.5 text-xs font-semibold text-muted-foreground">
                                        {{ etichettaFornitori(categoria.fornitori_count) }} in questa categoria
                                    </p>
                                    <ul class="max-h-64 overflow-y-auto py-1">
                                        <li v-for="fornitore in categoria.fornitori" :key="fornitore.id">
                                            <Link
                                                :href="fornitore.url"
                                                class="flex items-center justify-between gap-3 px-3.5 py-2 text-sm transition-colors hover:bg-muted"
                                            >
                                                <span class="min-w-0">
                                                    <span class="block truncate font-medium text-foreground">{{ fornitore.nome }}</span>
                                                    <span v-if="fornitore.comune || fornitore.indirizzo" class="block truncate text-xs text-muted-foreground">
                                                        {{ fornitore.comune || fornitore.indirizzo }}
                                                    </span>
                                                </span>
                                                <ChevronRight class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                            </Link>
                                        </li>
                                    </ul>
                                </PopoverContent>
                            </Popover>
                            <span v-else class="shrink-0 text-xs whitespace-nowrap text-muted-foreground">{{ etichettaFornitori(0) }}</span>

                            <DropdownMenu v-if="puoModificare">
                                <DropdownMenuTrigger as-child>
                                    <button
                                        type="button"
                                        data-azione="menu-categoria"
                                        :aria-label="`Azioni per ${categoria.name}`"
                                        class="inline-flex size-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    >
                                        <Ellipsis class="size-4" aria-hidden="true" />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="w-[175px]">
                                    <DropdownMenuItem data-azione-menu="modifica" class="cursor-pointer" @select="modifica(categoria)">
                                        <FilePenLine class="size-4 shrink-0" aria-hidden="true" />
                                        <span>Modifica</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        data-azione-menu="elimina"
                                        class="cursor-pointer text-red-600 focus:text-red-600 dark:text-red-400"
                                        @select="elimina(categoria)"
                                    >
                                        <Trash2 class="size-4 shrink-0" aria-hidden="true" />
                                        <span>Elimina</span>
                                    </DropdownMenuItem>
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
                    <p v-if="cercaAttiva" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">Prova con un’altra parola.</p>
                    <p v-else-if="puoCreare" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                        «Nuova categoria» in alto crea la prima.
                    </p>
                </div>
            </div>
        </div>

        <FinestraCategoriaFornitore v-model:open="finestraAperta" :categoria="daModificare" />

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            title="Eliminare la categoria?"
            :description="`«${eliminazione.daEliminare.value?.name ?? ''}» sparisce dall’elenco: nessun fornitore la usa.`"
            confirm-text="Elimina"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="eliminaCategoria"
        />

        <!-- La categoria che qualcuno usa: il server la rifiuterebbe, quindi si dice chi la usa e si porta alla sua scheda. -->
        <Dialog :open="bloccata !== null" @update:open="(v: boolean) => { if (!v) eliminazione.conclusa(); }">
            <DialogContent class="sm:max-w-md" data-finestra-bloccata>
                <DialogHeader class="text-left">
                    <DialogTitle>{{ trans('fornitori.categorie.blocked_title') }}</DialogTitle>
                    <DialogDescription>
                        {{
                            transChoice('fornitori.categorie.blocked_intro', bloccata?.fornitori_count ?? 0, {
                                count: String(bloccata?.fornitori_count ?? 0),
                                categoria: bloccata?.name ?? '',
                            })
                        }}
                    </DialogDescription>
                </DialogHeader>

                <ul class="max-h-64 space-y-1 overflow-y-auto">
                    <li v-for="f in bloccata?.fornitori ?? []" :key="f.id">
                        <Link
                            :href="f.url"
                            class="flex items-center justify-between gap-3 rounded-lg border border-border px-3 py-2 text-sm transition-colors hover:bg-muted"
                        >
                            <span class="min-w-0">
                                <span class="block truncate font-semibold">{{ f.nome }}</span>
                                <span v-if="f.comune || f.indirizzo" class="block truncate text-xs text-muted-foreground">{{ f.comune || f.indirizzo }}</span>
                            </span>
                            <ChevronRight class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        </Link>
                    </li>
                </ul>

                <p class="text-xs text-muted-foreground">{{ trans('fornitori.categorie.blocked_how') }}</p>

                <div class="flex justify-end">
                    <button
                        type="button"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        @click="eliminazione.conclusa()"
                    >
                        {{ trans('fornitori.categorie.blocked_close') }}
                    </button>
                </div>
            </DialogContent>
        </Dialog>

        <GuidaSchedaFornitore :open="guidaAperta" variante="categorie" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
