<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La barra delle pagine «Allegati» e «Commenti» dello studio (decisione 940), come quella dell'archivio: la ricerca,
 * «Tutti i condomini» (uno, con il numero accanto), il menu «Filtri» con le date in fondo, il conteggio, e sotto le
 * etichette dei filtri accesi con «Azzera filtri».
 *
 * Con qualcosa di scelto (`inSelezione`) la riga dei filtri lascia il posto allo slot `selezione`, la riga delle azioni
 * in blocco; la casella di tutti (slot `casella`) sta a sinistra della ricerca (decisione 944). Le etichette restano sotto.
 *
 * La barra sceglie e basta: la pagina riceve ogni cambio e fa la visita. La ricerca parte 300 millisecondi dopo l'ultimo
 * tasto, e non riparte se il testo è lo stesso.
 */
import { computed, ref, watch } from 'vue';
import { watchDebounced } from '@vueuse/core';
import { Check, ChevronDown, Search, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import FiltroDalAl from '@/components/FiltroDalAl.vue';
import MenuFiltriAGruppi, { type GruppoFiltri } from '@/components/MenuFiltriAGruppi.vue';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { giornoItaliano } from '@/lib/giorno';

const props = defineProps<{
    cerca: string;
    segnapostoRicerca: string;
    etichettaRicerca: string;
    condomini: Array<{ id: number; nome: string }>;
    perCondominio: Record<string, number> | null;
    condominio: number | null;
    gruppi: GruppoFiltri[];
    voci: string[];
    /** Il titolo delle date nel menu: «Caricati» o «Scritti». */
    titoloDate: string;
    dal: string;
    al: string;
    /** L'elemento scelto dall'Action inbox («Segnalazione: Il cancello…»), che l'etichetta toglie. */
    elemento: string | null;
    conteggio: string;
    /** C'è una card scelta: «Azzera filtri» la toglie insieme al resto. */
    conCard: boolean;
    /** C'è almeno una riga scelta: al posto dei filtri lo slot `selezione`. */
    inSelezione?: boolean;
}>();

const emit = defineEmits<{
    (e: 'cerca', testo: string): void;
    (e: 'condominio', id: number | null): void;
    (e: 'voci', voci: string[]): void;
    (e: 'date', date: { dal: string; al: string }): void;
    (e: 'togli-elemento'): void;
    (e: 'azzera'): void;
}>();

// ── Ricerca ──────────────────────────────────────────────────────────────────────────────────────────────────────────
const ricerca = ref(props.cerca);
const ultimaInviata = ref(props.cerca.trim());

watchDebounced(
    ricerca,
    (nuovo) => {
        const pulito = nuovo.trim();
        if (pulito === ultimaInviata.value) return;
        ultimaInviata.value = pulito;
        emit('cerca', pulito);
    },
    { debounce: 300 },
);

// «Azzera filtri» e i collegamenti svuotano la ricerca dal server: la casella segue.
watch(
    () => props.cerca,
    (nuovo) => {
        if (nuovo.trim() !== ricerca.value.trim()) {
            ricerca.value = nuovo;
            ultimaInviata.value = nuovo.trim();
        }
    },
);

function azzeraRicerca(): void {
    ricerca.value = '';
    if (ultimaInviata.value !== '') {
        ultimaInviata.value = '';
        emit('cerca', '');
    }
}

// ── «Tutti i condomini»: uno solo, con quante righe ci stanno ────────────────────────────────────────────────────────
const condominiAperto = ref(false);
const ricercaCondomini = ref('');

watch(condominiAperto, (aperto) => {
    if (aperto) ricercaCondomini.value = '';
});

const condominiFiltrati = computed(() => {
    const q = ricercaCondomini.value.trim().toLowerCase();
    return q ? props.condomini.filter((c) => c.nome.toLowerCase().includes(q)) : props.condomini;
});

const nomeCondominio = computed(() => props.condomini.find((c) => c.id === props.condominio)?.nome ?? null);

function righeNelCondominio(id: number): number {
    return Number(props.perCondominio?.[String(id)] ?? 0);
}

function scegliCondominio(id: number | null): void {
    condominiAperto.value = false;
    if (id !== props.condominio) emit('condominio', id);
}

// ── «Filtri» e date ──────────────────────────────────────────────────────────────────────────────────────────────────
const dateAccese = computed(() => (props.dal ? 1 : 0) + (props.al ? 1 : 0));

function etichettaVoce(valore: string): string {
    for (const gruppo of props.gruppi) {
        const voce = gruppo.voci.find((v) => v.valore === valore);
        if (voce) return voce.etichetta;
    }
    return valore;
}

const vociVisibili = computed(() => props.voci.filter((v) => props.gruppi.some((g) => g.voci.some((x) => x.valore === v))));

function togliVoce(valore: string): void {
    emit('voci', props.voci.filter((v) => v !== valore));
}

function cambiaData(quale: 'dal' | 'al', giorno: string): void {
    const prossime = { dal: props.dal, al: props.al, [quale]: giorno || '' };
    if (prossime.dal !== props.dal || prossime.al !== props.al) emit('date', prossime);
}

const haChip = computed(
    () => !!props.elemento || props.condominio !== null || vociVisibili.value.length > 0 || dateAccese.value > 0,
);
const haFiltri = computed(() => haChip.value || props.cerca.trim() !== '' || props.conCard);

defineExpose({ haFiltri });
</script>

<template>
    <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
        <slot v-if="inSelezione" name="selezione" />
        <div v-else data-riga-filtri class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                <div class="flex w-full items-center gap-2 sm:max-w-[300px] sm:flex-1">
                    <slot name="casella" />
                    <div class="relative min-w-0 flex-1">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            v-model="ricerca"
                            type="text"
                            autocomplete="off"
                            data-campo="cerca"
                            :placeholder="segnapostoRicerca"
                            :aria-label="etichettaRicerca"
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

                <Popover v-model:open="condominiAperto">
                    <PopoverTrigger as-child>
                        <button
                            type="button"
                            data-filtro-condomini
                            aria-label="Filtra per condominio"
                            :aria-expanded="condominiAperto ? 'true' : 'false'"
                            class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-[190px]"
                            :class="condominiAperto ? 'border-foreground' : 'border-border hover:border-border/80'"
                        >
                            <span class="min-w-0 truncate" :class="nomeCondominio ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'">
                                {{ nomeCondominio ?? 'Tutti i condomini' }}
                            </span>
                            <ChevronDown
                                class="size-3.5 shrink-0 text-muted-foreground transition-transform duration-150"
                                :class="condominiAperto ? 'rotate-180' : ''"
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
                            <button
                                type="button"
                                data-opzione-condominio=""
                                class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                                :class="condominio === null ? 'bg-muted font-semibold' : ''"
                                @click="scegliCondominio(null)"
                            >
                                <span class="min-w-0 flex-1 truncate text-foreground">Tutti i condomini</span>
                                <Check v-if="condominio === null" class="size-3.5 shrink-0" aria-hidden="true" />
                            </button>
                            <p v-if="condominiFiltrati.length === 0" class="px-2.5 py-3 text-center text-xs text-muted-foreground">
                                Nessun condominio trovato.
                            </p>
                            <button
                                v-for="opzione in condominiFiltrati"
                                :key="opzione.id"
                                type="button"
                                :data-opzione-condominio="opzione.id"
                                class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                                :class="condominio === opzione.id ? 'bg-muted font-semibold' : ''"
                                @click="scegliCondominio(opzione.id)"
                            >
                                <span class="min-w-0 flex-1 truncate text-foreground">{{ opzione.nome }}</span>
                                <span
                                    class="shrink-0 tabular-nums text-muted-foreground"
                                >
                                    {{ righeNelCondominio(opzione.id) }}
                                </span>
                                <Check v-if="condominio === opzione.id" class="size-3.5 shrink-0" aria-hidden="true" />
                            </button>
                        </div>
                    </PopoverContent>
                </Popover>

                <MenuFiltriAGruppi
                    :gruppi="gruppi"
                    :model-value="voci"
                    :altri-accesi="dateAccese"
                    aria-label="Altri filtri"
                    @update:model-value="emit('voci', $event)"
                    @pulisci="emit('date', { dal: '', al: '' })"
                >
                    <template #dopo>
                        <FiltroDalAl :titolo="titoloDate" :dal="dal" :al="al" @date="emit('date', $event)" />
                    </template>
                </MenuFiltriAGruppi>
            </div>

            <span data-conteggio class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">{{ conteggio }}</span>
        </div>

        <div v-if="haChip" data-chip-filtri class="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-2">
            <BadgeElenco
                v-if="elemento"
                data-testid="filtro-elemento"
                class="border-border bg-muted/60 text-foreground"
            >
                <span>{{ elemento }}</span>
                <button
                    type="button"
                    class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                    aria-label="Togli il filtro dell'elemento"
                    @click="emit('togli-elemento')"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </BadgeElenco>
            <BadgeElenco
                v-if="nomeCondominio"
                data-chip-condominio
                class="border-border bg-muted/60 text-foreground"
            >
                <span>{{ nomeCondominio }}</span>
                <button
                    type="button"
                    class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                    :aria-label="`Togli filtro ${nomeCondominio}`"
                    @click="emit('condominio', null)"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </BadgeElenco>
            <BadgeElenco
                v-for="voce in vociVisibili"
                :key="`voce-${voce}`"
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
            <BadgeElenco
                v-for="quale in (['dal', 'al'] as const).filter((q) => !!props[q])"
                :key="`data-${quale}`"
                :data-chip-data="quale"
                class="border-border bg-muted/60 text-foreground"
            >
                <span>{{ quale === 'dal' ? 'Dal' : 'Al' }} {{ giornoItaliano(props[quale]) }}</span>
                <button
                    type="button"
                    class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                    :aria-label="`Togli il filtro ${quale === 'dal' ? 'dal' : 'al'} giorno`"
                    @click="cambiaData(quale, '')"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </BadgeElenco>
            <button
                type="button"
                data-azione="azzera-filtri"
                class="cursor-pointer px-1 text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                @click="emit('azzera')"
            >
                Azzera filtri
            </button>
        </div>
    </div>
</template>
