<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra di una categoria dell'archivio che non si può eliminare, perché qualcosa la usa (decisione 1356).
 *
 * - Chi può modificare i documenti li sposta da qui in un'altra categoria: **tutti insieme** (le caselle, «Sposta in» e
 *   «Sposta») oppure **ognuno dove serve**, con il menu «Sposta in» della sua riga, che lo sposta subito. Il documento
 *   perde questa categoria e prende l'altra; le sue altre restano.
 * - Gli allegati delle schede (fatture, persone, fornitori) non si elencano: stanno in una riga sola con il loro numero,
 *   e si spostano tutti insieme.
 * - Spostato qualcosa, la riga se ne va con la risposta del server; spostato tutto, la pagina chiede se eliminarla
 *   (`spostati`).
 * - Senza il permesso di modificare, la finestra dice soltanto chi la usa, con i nomi che aprono l'archivio.
 * - «Fatture» la usa il programma: si rinomina e non si elimina, e la finestra lo dice e basta.
 */
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Check, ChevronDown, FileText, FolderInput, Minus, Paperclip } from 'lucide-vue-next';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import type { Categoria } from '@/types/categorie';

const props = defineProps<{
    open: boolean;
    categoria: Categoria | null;
    /** Tutte le categorie, non solo quelle della pagina: i menu «Sposta in». */
    categorie: Array<{ id: number; name: string }>;
    puoSpostare: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', aperta: boolean): void;
    /** Lo spostamento è riuscito e la pagina ha già i numeri nuovi. */
    (e: 'spostati'): void;
}>();

const { generateRoute } = usePermission();

const documenti = computed(() => props.categoria?.documenti ?? []);
const numeroDocumenti = computed(() => props.categoria?.documenti_count ?? 0);
const numeroAllegati = computed(() => props.categoria?.allegati_count ?? 0);
const delProgramma = computed(() => Boolean(props.categoria?.del_programma));
const conSpostamento = computed(() => props.puoSpostare && !delProgramma.value);

// ── Che cosa dice ────────────────────────────────────────────────────────────────────────────────────────────────
const nome = computed(() => props.categoria?.name ?? '');

const descrizione = computed(() => {
    if (delProgramma.value) return trans('documenti.categoria_bloccata.del_programma');
    if (numeroDocumenti.value > 0) {
        return conSpostamento.value
            ? numeroDocumenti.value === 1
                ? `C’è un documento che usa «${nome.value}». Spostalo in un’altra categoria: quando non la usa più nessuno, si elimina.`
                : `Ci sono ${numeroDocumenti.value} documenti che usano «${nome.value}». Spostali in un’altra categoria, tutti insieme o ognuno dove serve: quando non la usa più nessuno, si elimina.`
            : transChoice('documenti.categoria_bloccata.intro', numeroDocumenti.value, { count: String(numeroDocumenti.value), nome: nome.value });
    }
    if (numeroAllegati.value > 0) {
        if (conSpostamento.value) {
            return numeroAllegati.value === 1
                ? `C’è un allegato che usa «${nome.value}», nella scheda di una fattura, di una persona o di un fornitore. Spostalo in un’altra categoria: quando non la usa più nessuno, si elimina.`
                : `Ci sono ${numeroAllegati.value} allegati che usano «${nome.value}», nelle schede di fatture, persone o fornitori. Spostali in un’altra categoria: quando non la usa più nessuno, si elimina.`;
        }
        return testoAllegati.value;
    }
    return '';
});

// Senza il permesso di spostare: dove stanno gli allegati, perché l'archivio non li mostra.
const testoAllegati = computed(() => {
    const n = numeroAllegati.value;
    if (n === 0) return '';
    const conDocumenti = numeroDocumenti.value > 0;
    if (n === 1) {
        return conDocumenti
            ? 'La usa anche un allegato, nella scheda di una fattura, di una persona o di un fornitore: si cambia da lì.'
            : `C’è un allegato che usa «${nome.value}», nella scheda di una fattura, di una persona o di un fornitore: si cambia da lì.`;
    }
    return conDocumenti
        ? `La usano anche ${n} allegati, nelle schede di fatture, persone o fornitori: si cambiano da lì.`
        : `Ci sono ${n} allegati che usano «${nome.value}», nelle schede di fatture, persone o fornitori: si cambiano da lì.`;
});

const rigaAllegati = computed(() =>
    numeroAllegati.value === 1 ? '1 allegato nelle schede di fatture, persone o fornitori' : `${numeroAllegati.value} allegati nelle schede di fatture, persone o fornitori`,
);

function urlDocumento(nomeDocumento: string): string {
    return route(generateRoute('documenti.index'), { name: nomeDocumento });
}

// ── Le scelte ────────────────────────────────────────────────────────────────────────────────────────────────────
// All'apertura tutto scelto: il caso di chi vuole eliminare la categoria è spostare tutto.
const scelti = ref<number[]>([]);
const allegatiScelti = ref(false);
const destinazione = ref<string | null>(null);
const inCorso = ref(false);

watch(
    () => [props.open, props.categoria?.id] as const,
    ([aperta], prima) => {
        if (!aperta || (prima && prima[0] && prima[1] === props.categoria?.id)) return;
        scelti.value = documenti.value.map((d) => d.id);
        allegatiScelti.value = numeroAllegati.value > 0;
        destinazione.value = null;
    },
    { immediate: true },
);

// Con la risposta del server le righe spostate se ne vanno: le scelte restano su quelle rimaste.
watch(documenti, (righe) => {
    const ancora = new Set(righe.map((d) => d.id));
    scelti.value = scelti.value.filter((id) => ancora.has(id));
});
watch(numeroAllegati, (n) => {
    if (n === 0) allegatiScelti.value = false;
});

const righeTotali = computed(() => documenti.value.length + (numeroAllegati.value > 0 ? 1 : 0));
const righeScelte = computed(() => scelti.value.length + (allegatiScelti.value ? 1 : 0));

function alterna(id: number): void {
    scelti.value = scelti.value.includes(id) ? scelti.value.filter((v) => v !== id) : [...scelti.value, id];
}

function alternaTutti(): void {
    if (righeScelte.value > 0) {
        scelti.value = [];
        allegatiScelti.value = false;
    } else {
        scelti.value = documenti.value.map((d) => d.id);
        allegatiScelti.value = numeroAllegati.value > 0;
    }
}

const opzioni = computed<OpzioneFiltroSelect[]>(() =>
    props.categorie.filter((c) => c.id !== props.categoria?.id).map((c) => ({ value: String(c.id), label: c.name })),
);
const altreCategorie = computed(() => props.categorie.filter((c) => c.id !== props.categoria?.id));

const riepilogo = computed(() => {
    const parti: string[] = [];
    if (scelti.value.length > 0) parti.push(scelti.value.length === 1 ? '1 documento' : `${scelti.value.length} documenti`);
    if (allegatiScelti.value) parti.push(numeroAllegati.value === 1 ? '1 allegato' : `${numeroAllegati.value} allegati`);
    if (parti.length === 0) return 'Nessuno scelto';
    const scelta = parti.join(' e ');
    return destinazione.value ? `${scelta} in «${opzioni.value.find((o) => o.value === destinazione.value)?.label ?? ''}»` : `${scelta}: scegli dove`;
});

// ── Lo spostamento ───────────────────────────────────────────────────────────────────────────────────────────────
function sposta(ids: number[], allegati: boolean, verso: number): void {
    if (!props.categoria || inCorso.value) return;
    inCorso.value = true;
    router.post(
        route(generateRoute('categorie.sposta'), { categoria: props.categoria.id }),
        { a: verso, ids, allegati },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['categorie', 'meta', 'flash'],
            onSuccess: () => emit('spostati'),
            onFinish: () => {
                inCorso.value = false;
            },
        },
    );
}

function spostaScelti(): void {
    if (destinazione.value === null || righeScelte.value === 0) return;
    sposta([...scelti.value], allegatiScelti.value, Number(destinazione.value));
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <!-- Ancorata in alto (decisione 608): quando una riga se ne va la finestra si accorcia, ma non si sposta. -->
        <DialogContent class="top-[8vh] max-h-[85vh] translate-y-0 overflow-y-auto sm:max-w-md" data-finestra-bloccata>
            <DialogHeader class="text-left">
                <DialogTitle>{{ trans('documenti.categoria_bloccata.titolo') }}</DialogTitle>
                <DialogDescription v-if="descrizione">{{ descrizione }}</DialogDescription>
            </DialogHeader>

            <!-- Chi può spostare: le righe con la casella e il loro «Sposta in», poi la scelta comune in fondo -->
            <template v-if="conSpostamento && righeTotali > 0">
                <div data-righe-da-spostare class="min-w-0 rounded-lg border border-border bg-muted/35 p-1.5">
                    <button
                        v-if="righeTotali > 1"
                        type="button"
                        data-scegli-tutte-le-righe
                        class="flex w-full cursor-pointer items-center gap-2 border-b border-border/70 px-2 pt-1 pb-2 text-left text-xs font-medium text-muted-foreground"
                        @click="alternaTutti"
                    >
                        <span
                            class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
                            :class="righeScelte > 0 ? 'border-foreground bg-foreground text-background' : 'border-border bg-card'"
                        >
                            <Check v-if="righeScelte > 0 && righeScelte === righeTotali" class="size-3" aria-hidden="true" />
                            <Minus v-else-if="righeScelte > 0" class="size-3" aria-hidden="true" />
                        </span>
                        {{ righeScelte > 0 ? 'Togli la selezione' : 'Seleziona tutti' }}
                    </button>

                    <ul class="max-h-64 space-y-0.5 overflow-y-auto pt-1">
                        <li v-for="d in documenti" :key="d.id" :data-riga-documento="d.id" class="flex min-w-0 items-center gap-2 rounded-md px-2 py-1 hover:bg-muted">
                            <CasellaScelta :scelto="scelti.includes(d.id)" :etichetta="d.name" @scegli="alterna(d.id)" />
                            <FileText class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <Link
                                :href="urlDocumento(d.name)"
                                class="min-w-0 flex-1 truncate text-[13px] font-medium text-foreground underline-offset-2 hover:underline"
                                :title="d.name"
                                >{{ d.name }}</Link
                            >
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <button
                                        type="button"
                                        data-sposta-riga
                                        :disabled="inCorso"
                                        :aria-label="`Sposta «${d.name}» in un’altra categoria`"
                                        class="inline-flex h-[26px] shrink-0 cursor-pointer items-center gap-1 rounded-md border border-border bg-card px-2 text-xs font-medium text-foreground transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        Sposta in
                                        <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="max-h-72 w-56 overflow-y-auto p-1">
                                    <DropdownMenuLabel class="px-2 py-1 text-xs font-normal text-muted-foreground">Sposta solo questo in</DropdownMenuLabel>
                                    <DropdownMenuItem
                                        v-for="c in altreCategorie"
                                        :key="c.id"
                                        :data-verso="c.id"
                                        class="cursor-pointer rounded-md px-2 py-1.5 text-[13px]"
                                        @select="sposta([d.id], false, c.id)"
                                    >
                                        {{ c.name }}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </li>

                        <li v-if="numeroAllegati > 0" data-riga-allegati class="flex min-w-0 items-center gap-2 rounded-md px-2 py-1 hover:bg-muted">
                            <CasellaScelta :scelto="allegatiScelti" :etichetta="rigaAllegati" @scegli="allegatiScelti = !allegatiScelti" />
                            <Paperclip class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span class="min-w-0 flex-1 text-[13px] text-foreground">{{ rigaAllegati }}</span>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <button
                                        type="button"
                                        data-sposta-riga
                                        :disabled="inCorso"
                                        aria-label="Sposta gli allegati in un’altra categoria"
                                        class="inline-flex h-[26px] shrink-0 cursor-pointer items-center gap-1 rounded-md border border-border bg-card px-2 text-xs font-medium text-foreground transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        Sposta in
                                        <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="max-h-72 w-56 overflow-y-auto p-1">
                                    <DropdownMenuLabel class="px-2 py-1 text-xs font-normal text-muted-foreground">Sposta gli allegati in</DropdownMenuLabel>
                                    <DropdownMenuItem
                                        v-for="c in altreCategorie"
                                        :key="c.id"
                                        :data-verso="c.id"
                                        class="cursor-pointer rounded-md px-2 py-1.5 text-[13px]"
                                        @select="sposta([], true, c.id)"
                                    >
                                        {{ c.name }}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </li>
                    </ul>
                </div>

                <div class="min-w-0 space-y-1.5">
                    <label for="categoria-documenti-sposta" class="text-xs font-semibold text-foreground">Sposta quelli scelti in</label>
                    <MenuFiltroSelect
                        id="categoria-documenti-sposta"
                        v-model="destinazione"
                        :options="opzioni"
                        :clearable="false"
                        altezza-media
                        placeholder="Scegli una categoria"
                        placeholder-ricerca="Cerca categoria…"
                        testo-vuoto="Nessuna categoria trovata"
                        aria-label="La categoria in cui spostare quelli scelti"
                    />
                    <p class="text-xs text-muted-foreground">Le altre categorie di un documento restano.</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3">
                    <span data-riepilogo-spostamento class="min-w-0 text-xs text-muted-foreground">{{ riepilogo }}</span>
                    <!-- A destra anche quando, sul telefono, vanno sotto il riepilogo. -->
                    <div :class="[FILA_PULSANTI, 'ml-auto']">
                        <button
                            type="button"
                            data-azione="sposta-scelti"
                            :disabled="inCorso || destinazione === null || righeScelte === 0"
                            :class="PULSANTE_SCURO"
                            @click="spostaScelti"
                        >
                            <FolderInput :class="ICONA" aria-hidden="true" />
                            <span>Sposta</span>
                        </button>
                        <button type="button" data-azione="chiudi-bloccata" :class="PULSANTE_CHIARO" @click="emit('update:open', false)">Chiudi</button>
                    </div>
                </div>
            </template>

            <!-- Senza il permesso di spostare: chi la usa, con i nomi che aprono l'archivio -->
            <template v-else>
                <template v-if="categoria && !delProgramma">
                    <ul
                        v-if="documenti.length > 0"
                        data-documenti-che-la-usano
                        class="max-h-56 space-y-1 overflow-y-auto rounded-lg border border-border bg-muted/35 p-2"
                    >
                        <li v-for="d in documenti" :key="d.id">
                            <Link
                                :href="urlDocumento(d.name)"
                                class="flex items-center gap-2 rounded-md px-2 py-1 text-[13px] font-medium text-foreground underline-offset-2 hover:bg-muted hover:underline"
                            >
                                <FileText class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="min-w-0 flex-1 truncate">{{ d.name }}</span>
                            </Link>
                        </li>
                    </ul>
                    <p v-if="testoAllegati && numeroDocumenti > 0" data-allegati-che-la-usano class="text-sm text-muted-foreground">{{ testoAllegati }}</p>
                    <p v-if="numeroDocumenti > 0" class="text-sm text-muted-foreground">{{ trans('documenti.categoria_bloccata.come') }}</p>
                </template>

                <div :class="FILA_PULSANTI">
                    <button type="button" data-azione="chiudi-bloccata" :class="PULSANTE_CHIARO" @click="emit('update:open', false)">
                        {{ trans('documenti.categoria_bloccata.chiudi') }}
                    </button>
                </div>
            </template>
        </DialogContent>
    </Dialog>
</template>
