<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il campo del giorno del programma, al posto di quello del browser (`<input type="date">`, che ha la forma e la lingua del browser): il giorno si
 * scrive come gg/mm/aaaa, o si sceglie con l'icona del calendario, che apre il calendario in italiano, lo stesso dei filtri degli allegati e dei commenti.
 *
 * - `v-model`: il giorno come `aaaa-mm-gg`, o vuoto. Si mostra 14/12/2026 dai numeri della data, senza passare da un'ora: nessun giorno prima o dopo per il
 *   fuso. Il giorno scelto arriva dal calendario come data senza ora, e si scrive con i suoi numeri.
 * - Scritto: gli slash compaiono da soli, e un separatore scritto dopo una cifra sola la completa con lo zero («1/» diventa «01/»). Incollato: 14/12/2026,
 *   14-12-2026, 14.12.2026, 1/3/2026, 2026-12-14 e 14122026 diventano gg/mm/aaaa. Il giorno scritto vale quando il campo perde il focus o con Invio (che non invia il
 *   modulo): un giorno che non c'è o fuori dai limiti mostra l'errore sotto il campo, e il `v-model` non cambia finché il giorno non è giusto.
 * - `min` e `max` (facoltativi, `aaaa-mm-gg`, compresi): i giorni fuori sono spenti nel calendario e scritti danno l'errore. «Non dopo oggi» è `:max="oggi"`.
 * - `svuotabile`: la «×» accanto al giorno lo toglie, per i giorni facoltativi, e lo toglie anche il campo svuotato a mano. Senza, il campo svuotato a mano
 *   chiede un giorno. Spento (`disabled`), non si scrive, il calendario non si apre e la «×» non c'è.
 * - Al posto del titolo del calendario due menu, «Mese» e «Anno» (Coda 864): per un giorno lontano non si preme la freccia venticinque volte. Gli anni vanno
 *   da quello di `min` (o dal 1990) a quello di `max` (o fra dieci anni), dal più recente; i mesi fuori dai limiti non ci sono. Le frecce restano, e i menu
 *   le seguono.
 * - `id`, `aria-label` e `data-testid` vanno al campo di testo; l'icona ha `data-testid` con `-calendario`, la «×» con `-togli`. `class` va al contenitore,
 *   che di serie è largo quanto chi lo contiene, e tiene il campo e sotto l'errore; l'altezza (`h-*`) va alla riga del campo, di serie alta 32 pixel. Accanto
 *   a un campo alto 36 pixel (l'ora, un `v-select` senza `menu-campo`, un pulsante) `class="h-9 text-sm"` lo mette in riga. Il contenitore è uno `span`: il
 *   campo può stare dentro un `<label>`, come quello del browser.
 * - Tastiera: Tab va al testo, poi all'icona, poi alla «×». Alt+Freccia giù nel testo, o Invio e lo spazio sull'icona, aprono il calendario; le frecce si
 *   muovono fra i giorni, Invio sceglie, Esc chiude e torna al testo (con un menu del mese o dell'anno aperto, il primo Esc chiude il menu).
 * - Senza un giorno il calendario apre sul mese di oggi nel fuso di Roma, o sul mese di `min` o di `max` quando oggi è fuori.
 */
import { computed, ref, shallowRef, useAttrs, useId, watch } from 'vue';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { parseDate, today, type DateValue } from '@internationalized/date';
import { PopoverAnchor } from 'reka-ui';
import { Calendar as IconaDelCalendario, X } from 'lucide-vue-next';
import InputError from '@/components/InputError.vue';
import { Calendar } from '@/components/ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { giornoDelCalendario, giornoIncollato, giornoItaliano, leggiGiornoScritto, mascheraDelGiorno } from '@/lib/giorno';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{
    modelValue: string | null | undefined;
    id?: string;
    ariaLabel?: string;
    dataTestid?: string;
    disabled?: boolean;
    min?: string;
    max?: string;
    svuotabile?: boolean;
}>(), { id: undefined, ariaLabel: undefined, dataTestid: undefined, disabled: false, min: undefined, max: undefined, svuotabile: false });
const emit = defineEmits<{ 'update:modelValue': [giorno: string] }>();
const attrs = useAttrs();

const aperto = ref(false);
/**
 * Le classi date al campo, divise in due: l'altezza va alla riga del campo, il resto al contenitore, che tiene anche l'errore sotto. Così in una griglia
 * accanto all'ora l'errore allunga la riga invece di prendere la colonna dell'ora.
 * shortcut: sposta solo le classi che cominciano con `h-` (non `md:h-9`, né `class` dato come oggetto o array); se servirà, l'altezza diventa una prop.
 */
const classi = computed(() => {
    const altezza: string[] = [];
    const resto: string[] = [];
    for (const classe of String(attrs.class ?? '').split(' ')) {
        if (classe.startsWith('h-')) altezza.push(classe);
        else if (classe !== '') resto.push(classe);
    }

    return { altezza: altezza.join(' '), resto: resto.join(' ') };
});
const campo = ref<HTMLInputElement | null>(null);

/** Una data senza ora dal testo `aaaa-mm-gg`; nessuna con un testo vuoto o sbagliato. */
function dataDelCalendario(iso: string | null | undefined): DateValue | undefined {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso.slice(0, 10))) return undefined;
    try {
        return parseDate(iso.slice(0, 10));
    } catch {
        return undefined;
    }
}

const giorno = computed(() => dataDelCalendario(props.modelValue));
const minimo = computed(() => dataDelCalendario(props.min));
const massimo = computed(() => dataDelCalendario(props.max));
const conLaX = computed(() => props.svuotabile && !!giorno.value && !props.disabled);

/** Il testo nel campo: il giorno del `v-model` come gg/mm/aaaa, o quello che si sta scrivendo. */
const testo = ref('');
const errore = ref('');

watch(() => props.modelValue, () => {
    testo.value = giorno.value ? giornoItaliano(props.modelValue) : '';
    errore.value = '';
}, { immediate: true });

/** Il mese che il calendario apre senza un giorno: oggi a Roma, dentro i limiti. */
const meseDaAprire = computed<DateValue>(() => {
    const oggi = today('Europe/Rome');
    if (minimo.value && oggi.compare(minimo.value) < 0) return minimo.value;
    if (massimo.value && oggi.compare(massimo.value) > 0) return massimo.value;

    return oggi;
});

/** Il mese che il calendario mostra: quello del giorno scelto (o quello da aprire) a ogni apertura, poi dove portano le frecce e i menu. */
const meseMostrato = shallowRef<DateValue>();
const inVista = computed<DateValue>(() => meseMostrato.value ?? giorno.value ?? meseDaAprire.value);
watch(aperto, (si) => {
    if (si) meseMostrato.value = giorno.value ?? meseDaAprire.value;
});

const MESI = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

const primaDelMinimo = (anno: number, mese: number) => !!minimo.value && (anno < minimo.value.year || (anno === minimo.value.year && mese < minimo.value.month));
const dopoIlMassimo = (anno: number, mese: number) => !!massimo.value && (anno > massimo.value.year || (anno === massimo.value.year && mese > massimo.value.month));

const annoInVista = computed(() => inVista.value.year);
const meseInVista = computed(() => inVista.value.month);

/** I mesi dell'anno mostrato dentro i limiti (quello mostrato c'è sempre, anche per un giorno scritto prima fuori dai limiti). */
const mesi = computed(() => MESI.map((label, i) => ({ value: i + 1, label }))
    .filter((m) => m.value === meseInVista.value || (!primaDelMinimo(annoInVista.value, m.value) && !dopoIlMassimo(annoInVista.value, m.value))));

const anni = computed(() => {
    const oggi = today('Europe/Rome').year;
    const primo = minimo.value?.year ?? Math.min(1990, massimo.value?.year ?? 1990);
    const ultimo = massimo.value?.year ?? Math.max(oggi + 10, primo + 10);
    const lista = Array.from({ length: Math.max(ultimo - primo + 1, 0) }, (_, i) => ultimo - i);
    if (!lista.includes(annoInVista.value)) lista.push(annoInVista.value);

    return lista.sort((a, b) => b - a).map((anno) => ({ value: anno, label: String(anno) }));
});

/** Il mese scelto dai menu, riportato dentro i limiti. */
function vaiA(anno: number, mese: number) {
    if (primaDelMinimo(anno, mese)) meseMostrato.value = minimo.value!.set({ day: 1 });
    else if (dopoIlMassimo(anno, mese)) meseMostrato.value = massimo.value!.set({ day: 1 });
    else meseMostrato.value = inVista.value.set({ year: anno, month: mese, day: 1 });
}

const idDeiMenu = useId();
const valoreDi = (voce: { value: number }) => voce.value;

/**
 * L'errore di un giorno fuori da `min` o `max`, o vuoto. Quando il limite superato è oggi (fuso Europe/Rome) si dice «dopo oggi» o «prima di oggi», come
 * nel resto del programma.
 */
function fuoriDaiLimiti(iso: string): string {
    const scelto = parseDate(iso);
    const oggi = today('Europe/Rome');
    const dopoIlMax = !!massimo.value && scelto.compare(massimo.value) > 0;
    const primaDelMin = !!minimo.value && scelto.compare(minimo.value) < 0;

    if (!dopoIlMax && !primaDelMin) return '';
    if (dopoIlMax && massimo.value!.compare(oggi) === 0) return 'Il giorno non può essere dopo oggi.';
    if (primaDelMin && minimo.value!.compare(oggi) === 0) return 'Il giorno non può essere prima di oggi.';
    if (minimo.value && massimo.value) return `Il giorno deve essere fra il ${giornoItaliano(props.min)} e il ${giornoItaliano(props.max)}.`;
    if (dopoIlMax) return `Il giorno non può essere dopo il ${giornoItaliano(props.max)}.`;

    return `Il giorno non può essere prima del ${giornoItaliano(props.min)}.`;
}

/** Il giorno scritto vale: all'uscita dal campo e con Invio. Finché non è giusto resta l'errore e il `v-model` non cambia. */
function conferma() {
    const scritto = testo.value.trim();
    if (!scritto) {
        errore.value = giorno.value && !props.svuotabile ? 'Inserisci un giorno.' : '';
        if (giorno.value && props.svuotabile) emit('update:modelValue', '');

        return;
    }
    const letto = leggiGiornoScritto(scritto);
    if ('errore' in letto) {
        errore.value = letto.errore === 'forma' ? 'Scrivi il giorno come gg/mm/aaaa.' : `Il ${scritto} non esiste.`;

        return;
    }
    errore.value = fuoriDaiLimiti(letto.giorno);
    if (errore.value) return;
    testo.value = giornoItaliano(letto.giorno);
    if (letto.giorno !== props.modelValue?.slice(0, 10)) emit('update:modelValue', letto.giorno);
}

/** La maschera mentre si scrive; il cursore resta dopo le stesse cifre, quando si corregge in mezzo al testo. */
function scrivi(evento: Event) {
    const el = evento.target as HTMLInputElement;
    const cancella = (evento as InputEvent).inputType?.startsWith('delete') ?? false;
    const cursore = el.selectionStart ?? el.value.length;
    const allaFine = cursore === el.value.length;
    const cifrePrima = el.value.slice(0, cursore).replace(/\D/g, '').length;
    // Cancellando, lo slash in fondo non torna: altrimenti da «14/» il tasto indietro non toglierebbe niente.
    const nuovo = cancella ? mascheraDelGiorno(el.value).replace(/\/$/, '') : mascheraDelGiorno(el.value);
    testo.value = nuovo;
    el.value = nuovo;
    if (allaFine) return;
    let posizione = 0;
    for (let cifre = 0; posizione < nuovo.length && cifre < cifrePrima; posizione++) if (/\d/.test(nuovo[posizione])) cifre++;
    el.setSelectionRange(posizione, posizione);
}

/**
 * Il giorno incollato prende il posto del testo: nelle forme che si riconoscono diventa gg/mm/aaaa, e solo cifre (14122026) passano dalla maschera
 * come scritte a mano; altrimenti resta com'è e all'uscita dà l'errore.
 */
function incolla(evento: ClipboardEvent) {
    const incollato = (evento.clipboardData?.getData('text') ?? '').trim();
    evento.preventDefault();
    testo.value = giornoIncollato(incollato) ?? (/^\d+$/.test(incollato) ? mascheraDelGiorno(incollato) : incollato);
}

/** Invio nel testo fa valere il giorno, senza inviare il modulo; Alt+Freccia giù apre il calendario. */
function tastoNelTesto(evento: KeyboardEvent) {
    if (evento.key === 'Enter') {
        evento.preventDefault();
        conferma();
    } else if (evento.key === 'ArrowDown' && evento.altKey) {
        evento.preventDefault();
        aperto.value = true;
    }
}

function scegli(valore: DateValue | undefined) {
    const iso = giornoDelCalendario(valore);
    if (iso) {
        testo.value = giornoItaliano(iso);
        errore.value = '';
        emit('update:modelValue', iso);
    }
    aperto.value = false;
}

/** Chiuso il calendario si torna al testo: con Esc, con un giorno scelto o con un clic su un'area vuota; non quando il clic ha portato il focus altrove. */
function chiuso(evento: Event) {
    evento.preventDefault();
    const attivo = document.activeElement;
    if (!attivo || attivo === document.body || attivo.closest('[data-testid="calendario-del-giorno"]')) campo.value?.focus();
}
</script>

<template>
    <span :class="cn('flex w-full min-w-0 flex-col text-xs', classi.resto)">
        <span :class="cn('relative flex h-8 w-full min-w-0', classi.altezza)">
            <Popover v-model:open="aperto">
                <PopoverAnchor as-child>
                    <input
                        :id="id"
                        ref="campo"
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="gg/mm/aaaa"
                        :value="testo"
                        :disabled="disabled"
                        :aria-label="ariaLabel"
                        :aria-invalid="errore ? 'true' : undefined"
                        :data-testid="dataTestid"
                        :class="cn(
                            'h-full w-full min-w-0 rounded-md border border-input bg-background px-3 tabular-nums text-slate-900 placeholder:text-muted-foreground',
                            'ring-offset-background focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60',
                            'dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder:text-slate-400',
                            errore && 'border-red-600 dark:border-red-500',
                            conLaX ? 'pr-14' : 'pr-8',
                        )"
                        @input="scrivi"
                        @paste="incolla"
                        @keydown="tastoNelTesto"
                        @blur="conferma"
                    />
                </PopoverAnchor>
                <PopoverTrigger as-child>
                    <button
                        type="button"
                        :disabled="disabled"
                        aria-label="Apri il calendario"
                        title="Apri il calendario"
                        :data-testid="dataTestid ? `${dataTestid}-calendario` : undefined"
                        class="absolute right-1.5 top-1/2 inline-flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded text-slate-500 hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-60 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    >
                        <IconaDelCalendario class="h-3.5 w-3.5" />
                    </button>
                </PopoverTrigger>
                <PopoverContent class="w-auto p-0 dark:border-slate-700 dark:bg-slate-950" align="start" data-testid="calendario-del-giorno" @close-auto-focus="chiuso">
                    <Calendar
                        :model-value="giorno"
                        :placeholder="inVista"
                        :min-value="minimo"
                        :max-value="massimo"
                        locale="it-IT"
                        initial-focus
                        prevent-deselect
                        @update:model-value="scegli"
                        @update:placeholder="(d: DateValue) => (meseMostrato = d)"
                    >
                        <template #titolo>
                            <div class="flex min-w-0 flex-1 items-center justify-center gap-1 text-sm">
                                <!-- Larghezze fisse: il calendario resta largo quanto la griglia dei giorni; «settembre» e l'anno ci stanno interi. -->
                                <div class="menu-campo menu-del-calendario w-[6.75rem] shrink-0" data-testid="mese-del-calendario">
                                    <label :for="`${idDeiMenu}-mese`" class="sr-only">Mese</label>
                                    <v-select
                                        :input-id="`${idDeiMenu}-mese`"
                                        :options="mesi"
                                        label="label"
                                        :reduce="valoreDi"
                                        :clearable="false"
                                        :model-value="meseInVista"
                                        @update:model-value="(m: number | null) => m !== null && vaiA(annoInVista, m)"
                                    />
                                </div>
                                <div class="menu-campo menu-del-calendario w-[4.75rem] shrink-0" data-testid="anno-del-calendario">
                                    <label :for="`${idDeiMenu}-anno`" class="sr-only">Anno</label>
                                    <v-select
                                        :input-id="`${idDeiMenu}-anno`"
                                        :options="anni"
                                        label="label"
                                        :reduce="valoreDi"
                                        :clearable="false"
                                        :model-value="annoInVista"
                                        @update:model-value="(a: number | null) => a !== null && vaiA(a, meseInVista)"
                                    />
                                </div>
                            </div>
                        </template>
                    </Calendar>
                </PopoverContent>
            </Popover>
            <button
                v-if="conLaX"
                type="button"
                class="absolute right-8 top-1/2 inline-flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded text-slate-400 hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-ring dark:text-slate-500 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                aria-label="Togli il giorno"
                title="Togli il giorno"
                :data-testid="dataTestid ? `${dataTestid}-togli` : undefined"
                @click="emit('update:modelValue', '')"
            >
                <X class="h-3.5 w-3.5" />
            </button>
        </span>
        <InputError v-if="errore" :message="errore" class="mt-1" />
    </span>
</template>
