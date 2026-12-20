<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Stampa» degli elenchi dello studio (decisione 1466, la forma B della bozza): a sinistra le colonne, a destra la prima pagina in
 * piccolo, che cambia mentre si sceglie. Serve a tutto l'elenco (dal menu «Esporta») e alle righe scelte (dalla barra in blocco): le colonne,
 * le righe da mostrare e l'indirizzo del PDF li passa la pagina.
 *
 * - Il nome è la prima colonna e c'è sempre: spuntato e fermo.
 * - Il foglio si sceglie da solo finché l'amministratore non lo cambia (più di quattro colonne, orizzontale); la sua scelta poi resta.
 * - La scelta resta per la prossima stampa, una per elenco (`lib/esporta/stampaElenco.ts`).
 * - Il foglio in piccolo usa le righe che la pagina ha già: è la forma della prima pagina, non il suo contenuto preciso. Il numero delle
 *   pagine non si scrive: dipende da quanto vanno a capo le celle, e la pagina non lo sa.
 * - Sotto `md` la finestra sale dal basso: le colonne a righe con un interruttore e un esempio, il foglio in due schede, niente foglio in piccolo.
 */
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useElementSize, useMediaQuery } from '@vueuse/core';
import { RadioGroupItem } from 'reka-ui';
import { Printer, RectangleHorizontal, RectangleVertical, X } from 'lucide-vue-next';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Drawer, DrawerContent, DrawerDescription, DrawerHeader, DrawerTitle } from '@/components/ui/drawer';
import { Item, ItemActions, ItemContent, ItemDescription, ItemTitle } from '@/components/ui/item';
import { RadioGroup } from '@/components/ui/radio-group';
import { Switch } from '@/components/ui/switch';
import type { ColonnaDaStampare, RigaDellaPagina } from '@/lib/esporta/colonneDegliElenchi';
import { colonneValide, foglioDaSolo, leggiScelta, riepilogoDellaStampa, salvaScelta, type ElencoEsportabile, type Foglio } from '@/lib/esporta/stampaElenco';
import { CROCETTA, FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

const props = defineProps<{
    elenco: ElencoEsportabile;
    colonne: ColonnaDaStampare[];
    /** Le righe che la pagina ha già, per il foglio in piccolo e per gli esempi sul telefono. */
    righe: RigaDellaPagina[];
    /** «Stampa l'elenco delle anagrafiche» */
    titolo: string;
    /** «620 anagrafiche, con i filtri e la ricerca di ora.» oppure «Le 3 anagrafiche scelte.» */
    descrizione: string;
    /** Il titolo e la riga sotto, come escono sul foglio: «Anagrafiche», «620 anagrafiche». */
    titoloDelFoglio: string;
    rigaDelFoglio: string;
    /** L'indirizzo del PDF con le colonne e il foglio scelti. */
    indirizzo: (stampa: { colonne: string[]; foglio: Foglio }) => string;
}>();

const aperta = defineModel<boolean>('open', { default: false });

const telefono = useMediaQuery('(max-width: 767px)');
const studio = computed(() => (usePage().props as { studio_nome?: string | null }).studio_nome ?? null);

const chiavi = computed(() => props.colonne.map((c) => c.chiave));
const nome = computed(() => chiavi.value[0]);
const scelte = ref<string[]>([...chiavi.value]);
const foglioManuale = ref<Foglio | null>(null);

// La scelta si rilegge ogni volta che la finestra si apre: un'altra scheda del browser può averla cambiata.
watch(
    aperta,
    (adesso) => {
        if (!adesso) return;
        const salvata = leggiScelta(props.elenco, chiavi.value);
        scelte.value = salvata.colonne;
        foglioManuale.value = salvata.foglio;
    },
    { immediate: true },
);

const foglio = computed<Foglio>(() => foglioManuale.value ?? foglioDaSolo(scelte.value.length));
const colonneDelFoglio = computed(() => props.colonne.filter((c) => scelte.value.includes(c.chiave)));
const riepilogo = computed(() => riepilogoDellaStampa(scelte.value.length, foglio.value));
const indirizzoDelPdf = computed(() => props.indirizzo({ colonne: scelte.value, foglio: foglio.value }));

function salva() {
    salvaScelta(props.elenco, { colonne: scelte.value, foglio: foglioManuale.value });
}

function alterna(chiave: string, accesa: boolean) {
    if (chiave === nome.value) return;
    const volute = accesa ? [...scelte.value, chiave] : scelte.value.filter((c) => c !== chiave);
    scelte.value = colonneValide(chiavi.value, volute);
    salva();
}

function tutte(accese: boolean) {
    scelte.value = accese ? [...chiavi.value] : [nome.value];
    salva();
}

function scegliFoglio(v: unknown) {
    if (v !== 'verticale' && v !== 'orizzontale') return;
    foglioManuale.value = v;
    salva();
}

/** L'esempio sotto il nome della colonna, sul telefono: il primo valore che le righe della pagina hanno. */
function esempio(colonna: ColonnaDaStampare): string {
    for (const riga of props.righe) {
        const valore = colonna.valore(riga);
        if (valore !== '') return valore;
    }
    return '—';
}

// ── Il foglio in piccolo ─────────────────────────────────────────────────────────────────────────────────────────────────
// Il foglio si disegna una volta e mezza più grande di un A4 a 96 punti per pollice (i caratteri della tabella, 8 punti nel PDF, sono 16 px) e
// poi si rimpicciolisce per stare nel riquadro: così le misure sono quelle del PDF (i margini di `PdfService`, 12 mm ai lati e il corpo a 40 mm
// dall'alto) e nessun carattere è scritto più piccolo di quello che si legge.
const CARTA: Record<Foglio, { larghezza: number; altezza: number }> = {
    verticale: { larghezza: 1191, altezza: 1684 },
    orizzontale: { larghezza: 1684, altezza: 1191 },
};
const riquadro = ref<HTMLElement | null>(null);
const { width: larghezzaRiquadro } = useElementSize(riquadro);
// Il riquadro ha la forma del foglio orizzontale: quello orizzontale lo riempie, quello verticale ci sta in altezza.
const altezzaRiquadro = computed(() => Math.round((larghezzaRiquadro.value * CARTA.orizzontale.altezza) / CARTA.orizzontale.larghezza));
const scala = computed(() => {
    const carta = CARTA[foglio.value];
    if (larghezzaRiquadro.value === 0) return 0;
    return Math.min(larghezzaRiquadro.value / carta.larghezza, altezzaRiquadro.value / carta.altezza);
});
const sommaPesi = computed(() => colonneDelFoglio.value.reduce((s, c) => s + c.peso, 0) || 1);
const larghezza = (c: ColonnaDaStampare) => `${((c.peso / sommaPesi.value) * 100).toFixed(2)}%`;

const SEGMENTO = 'flex min-h-8 w-full cursor-pointer items-center justify-center gap-1.5 px-3 py-1.5 text-center text-xs leading-snug transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring';
const SEGMENTO_ACCESO = 'bg-slate-900 font-semibold text-white dark:bg-white dark:text-slate-900';
const SEGMENTO_SPENTO = 'bg-white font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 dark:bg-slate-950 dark:text-slate-300 dark:hover:bg-slate-900';
const FOGLI: Array<{ valore: Foglio; nome: string; icona: typeof RectangleVertical }> = [
    { valore: 'verticale', nome: 'Verticale', icona: RectangleVertical },
    { valore: 'orizzontale', nome: 'Orizzontale', icona: RectangleHorizontal },
];
</script>

<template>
    <!-- Il computer: la finestra ancorata in alto (decisione 608), il contenuto scorre dentro, il riepilogo e i pulsanti fissi nel piede. -->
    <Dialog v-if="!telefono" v-model:open="aperta">
        <DialogContent class="top-[5vh] flex max-h-[90vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[880px]" data-testid="finestra-stampa-elenco">
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pb-3 pr-12 text-left dark:border-slate-800">
                <DialogTitle>{{ titolo }}</DialogTitle>
                <DialogDescription>{{ descrizione }} Scegli le colonne: il foglio qui accanto cambia con te.</DialogDescription>
            </DialogHeader>

            <div class="grid min-h-0 flex-1 grid-cols-[200px_minmax(0,1fr)] gap-6 overflow-y-auto px-5 py-4" data-testid="corpo-finestra">
                <section>
                    <h3 class="mb-2 text-sm font-semibold text-foreground">Colonne</h3>
                    <ul class="space-y-0.5">
                        <li v-for="c in colonne" :key="c.chiave">
                            <label class="flex cursor-pointer items-center gap-2.5 rounded-md py-1.5 text-sm" :class="c.chiave === nome ? 'cursor-default' : ''" :data-colonna="c.chiave">
                                <Checkbox
                                    :model-value="scelte.includes(c.chiave)"
                                    :disabled="c.chiave === nome"
                                    @update:model-value="(v: boolean | 'indeterminate') => alterna(c.chiave, v === true)"
                                />
                                <span :class="scelte.includes(c.chiave) ? 'text-foreground' : 'text-muted-foreground'">
                                    {{ c.etichetta }}<span v-if="c.chiave === nome" class="text-muted-foreground"> · sempre</span>
                                </span>
                            </label>
                        </li>
                    </ul>
                    <p class="mt-3 text-xs leading-snug text-muted-foreground">La scelta resta per la prossima stampa.</p>
                </section>

                <section class="flex min-w-0 flex-col items-stretch gap-3 rounded-xl bg-slate-100 p-4 dark:bg-slate-900">
                    <RadioGroup
                        :model-value="foglio"
                        aria-label="Il foglio"
                        class="mx-auto grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 dark:border-slate-700 dark:bg-slate-700"
                        data-testid="scelta-foglio"
                        @update:model-value="scegliFoglio"
                    >
                        <RadioGroupItem
                            v-for="f in FOGLI"
                            :key="f.valore"
                            :value="f.valore"
                            :data-foglio="f.valore"
                            :data-acceso="foglio === f.valore ? 'si' : 'no'"
                            :class="[SEGMENTO, foglio === f.valore ? SEGMENTO_ACCESO : SEGMENTO_SPENTO]"
                        >
                            <component :is="f.icona" class="size-3.5 shrink-0" aria-hidden="true" />
                            {{ f.nome }}
                        </RadioGroupItem>
                    </RadioGroup>

                    <!-- La prima pagina in piccolo: la carta è bianca anche nel tema scuro, come esce dalla stampante. -->
                    <div ref="riquadro" class="relative w-full" :style="{ height: `${altezzaRiquadro}px` }" aria-hidden="true">
                        <div
                            class="absolute top-0 left-1/2 overflow-hidden"
                            :style="{ width: `${CARTA[foglio].larghezza * scala}px`, height: `${CARTA[foglio].altezza * scala}px`, transform: 'translateX(-50%)' }"
                        >
                            <div
                                class="origin-top-left bg-white text-[16px] text-neutral-900 shadow-md"
                                :style="{ width: `${CARTA[foglio].larghezza}px`, height: `${CARTA[foglio].altezza}px`, transform: `scale(${scala})`, padding: '57px 68px 0' }"
                                data-testid="foglio-in-piccolo"
                                :data-foglio-in-piccolo="foglio"
                            >
                                <div class="h-[170px]">
                                    <p v-if="studio" class="text-[22px] font-bold text-[#1e3a5f]">{{ studio }}</p>
                                </div>
                                <div class="mb-[15px] border-b-[3px] border-[#1e3a5f] pb-[9px]">
                                    <p class="text-[26px] font-bold text-[#1e3a5f]">{{ titoloDelFoglio }}</p>
                                    <p class="mt-[4px] text-[17px] text-[#444]">{{ rigaDelFoglio }}</p>
                                </div>
                                <table class="w-full table-fixed border-collapse text-[16px]">
                                    <thead>
                                        <tr class="bg-[#eef2f7] text-[#1e3a5f]">
                                            <th
                                                v-for="c in colonneDelFoglio"
                                                :key="c.chiave"
                                                :style="{ width: larghezza(c) }"
                                                class="border-b border-[#c0ccd8] px-[6px] py-[5px] text-left font-bold"
                                                :data-intestazione="c.chiave"
                                            >
                                                {{ c.etichetta }}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(riga, i) in righe" :key="i">
                                            <td
                                                v-for="(c, j) in colonneDelFoglio"
                                                :key="c.chiave"
                                                class="border-b border-[#e3e8ef] px-[6px] py-[5px] align-top break-words"
                                                :class="j === 0 ? 'font-bold' : ''"
                                            >
                                                {{ c.valore(riga) }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <p class="text-center text-xs text-muted-foreground">Così esce la prima pagina</p>
                </section>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5 border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-900/60" data-testid="piede-finestra">
                <p class="text-[13px] text-slate-600 dark:text-slate-300" role="status" data-testid="riepilogo-stampa">{{ riepilogo }}</p>
                <div :class="[FILA_PULSANTI, 'ml-auto']">
                    <a :href="indirizzoDelPdf" target="_blank" rel="noopener" :class="PULSANTE_SCURO" data-testid="stampa-elenco" @click="aperta = false">
                        <Printer :class="ICONA" aria-hidden="true" /> Stampa
                    </a>
                    <button type="button" :class="PULSANTE_CHIARO" @click="aperta = false"><X :class="ICONA" aria-hidden="true" /> Annulla</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>

    <!-- Il telefono: sale dal basso, le colonne a righe con l'interruttore, il foglio in due schede. -->
    <Drawer v-else v-model:open="aperta">
        <DrawerContent class="z-50 max-h-[92vh]">
            <!-- Gli attributi vanno su un elemento dentro: `DrawerContent` comincia con il portale, che non li porta. -->
            <div class="flex min-h-0 flex-1 flex-col" data-testid="finestra-stampa-elenco" data-cassetto-stampa>
                <DrawerHeader class="flex items-start justify-between gap-3 px-5 pt-3 pb-2 text-left">
                    <div class="min-w-0">
                        <DrawerTitle class="text-lg">{{ titolo }}</DrawerTitle>
                        <DrawerDescription class="mt-1">{{ descrizione }}</DrawerDescription>
                    </div>
                    <button type="button" :class="CROCETTA" @click="aperta = false">
                        <X class="size-4" aria-hidden="true" />
                        <span class="sr-only">Chiudi</span>
                    </button>
                </DrawerHeader>

                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-4" data-testid="corpo-finestra">
                    <div class="mt-2 mb-2 flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-foreground">Colonne</h3>
                        <p class="text-sm text-muted-foreground">
                            <button type="button" class="cursor-pointer underline underline-offset-4" data-testid="tutte-le-colonne" @click="tutte(true)">Tutte</button>
                            ·
                            <button type="button" class="cursor-pointer underline underline-offset-4" data-testid="solo-il-nome" @click="tutte(false)">Solo il nome</button>
                        </p>
                    </div>
                    <div class="overflow-hidden rounded-xl border border-border">
                        <Item
                            v-for="(c, i) in colonne"
                            :key="c.chiave"
                            size="sm"
                            class="rounded-none"
                            :class="i > 0 ? 'border-t-border' : ''"
                            :data-colonna="c.chiave"
                        >
                            <ItemContent class="min-w-0">
                                <ItemTitle>
                                    <span>{{ c.etichetta }}<span v-if="c.chiave === nome" class="font-normal text-muted-foreground"> · sempre</span></span>
                                </ItemTitle>
                                <ItemDescription class="truncate" data-testid="esempio">{{ esempio(c) }}</ItemDescription>
                            </ItemContent>
                            <ItemActions>
                                <Switch
                                    :model-value="scelte.includes(c.chiave)"
                                    :disabled="c.chiave === nome"
                                    :aria-label="c.etichetta"
                                    @update:model-value="(v: boolean) => alterna(c.chiave, v)"
                                />
                            </ItemActions>
                        </Item>
                    </div>

                    <h3 class="mt-5 mb-2 text-sm font-semibold text-foreground">Foglio</h3>
                    <div class="grid grid-cols-2 gap-2.5" role="radiogroup" aria-label="Il foglio" data-testid="scelta-foglio">
                        <button
                            v-for="f in FOGLI"
                            :key="f.valore"
                            type="button"
                            role="radio"
                            :aria-checked="foglio === f.valore"
                            :data-foglio="f.valore"
                            :data-acceso="foglio === f.valore ? 'si' : 'no'"
                            class="flex min-h-16 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border bg-card px-3 py-3 text-sm transition-colors"
                            :class="foglio === f.valore ? 'border-foreground font-semibold ring-1 ring-foreground' : 'border-border text-muted-foreground'"
                            @click="scegliFoglio(f.valore)"
                        >
                            <component :is="f.icona" class="size-5 shrink-0" aria-hidden="true" />
                            {{ f.nome }}
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5 border-t border-border px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]" data-testid="piede-finestra">
                    <p class="text-[13px] text-muted-foreground" role="status" data-testid="riepilogo-stampa">{{ riepilogo }}</p>
                    <div :class="[FILA_PULSANTI, 'ml-auto']">
                        <a :href="indirizzoDelPdf" target="_blank" rel="noopener" :class="PULSANTE_SCURO" data-testid="stampa-elenco" @click="aperta = false">
                            <Printer :class="ICONA" aria-hidden="true" /> Stampa
                        </a>
                        <button type="button" :class="PULSANTE_CHIARO" @click="aperta = false"><X :class="ICONA" aria-hidden="true" /> Annulla</button>
                    </div>
                </div>
            </div>
        </DrawerContent>
    </Drawer>
</template>
