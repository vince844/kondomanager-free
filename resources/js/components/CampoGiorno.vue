<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il campo del giorno del programma, al posto di quello del browser (`<input type="date">`, che ha la forma e la lingua del browser): un pulsante con il
 * giorno «gg/mm/aaaa» e l'icona del calendario, che apre il calendario in italiano, lo stesso dei filtri degli allegati e dei commenti.
 *
 * - `v-model`: il giorno come `aaaa-mm-gg`, o vuoto. Si mostra 14/12/2026 dai numeri della data, senza passare da un'ora: nessun giorno prima o dopo per il
 *   fuso. Il giorno scelto arriva dal calendario come data senza ora, e si scrive con i suoi numeri.
 * - `min` e `max` (facoltativi, `aaaa-mm-gg`): i giorni fuori sono spenti nel calendario. «Non dopo oggi» è `:max="oggi"`.
 * - `svuotabile`: la «×» accanto al giorno lo toglie, per i giorni facoltativi. Spento (`disabled`), il calendario non si apre e la «×» non c'è.
 * - Al posto del titolo del calendario due menu, «Mese» e «Anno» (Coda 864): per un giorno lontano non si preme la freccia venticinque volte. Gli anni vanno
 *   da quello di `min` (o dal 1990) a quello di `max` (o fra dieci anni), dal più recente; i mesi fuori dai limiti non ci sono. Le frecce restano, e i menu
 *   le seguono.
 * - L'aspetto è quello dei menu dell'elenco delle segnalazioni (decisione 1050 (5)): il campo come `MenuFiltroSelect` (fondo della card, bordo del tema che
 *   diventa scuro quando il calendario è aperto, la «×» prima dell'icona), il calendario nella stessa scatola dei menu, e i menu del mese e dell'anno sono
 *   `MenuFiltroSelect` (prima `vSelect`). Con l'anno aperto, quello mostrato si vede senza scorrere.
 * - `id`, `aria-label` e `data-testid` vanno al pulsante; `class` al contenitore, che di serie è largo quanto chi lo contiene e alto 32 pixel. Accanto a un
 *   campo alto 36 pixel (l'ora, un menu alto 36, un pulsante) `class="h-9 text-sm"` lo mette in riga, e gli angoli diventano quelli del menu alto 36
 *   (`rounded-lg`). Il contenitore è uno `span`: il campo può stare dentro un `<label>`, come quello del browser, e un clic sull'etichetta apre il calendario.
 * - Tastiera: Invio o lo spazio sul pulsante aprono il calendario, le frecce si muovono fra i giorni, Invio sceglie, Esc chiude e torna al pulsante (con un
 *   menu del mese o dell'anno aperto, il primo Esc chiude il menu).
 * - Senza un giorno il calendario apre sul mese di oggi nel fuso di Roma, o sul mese di `min` o di `max` quando oggi è fuori.
 */
import { computed, ref, shallowRef, useAttrs, useId, watch } from 'vue';
import { parseDate, today, type DateValue } from '@internationalized/date';
import { Calendar as IconaDelCalendario, X } from 'lucide-vue-next';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import { Calendar } from '@/components/ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { giornoDelCalendario, giornoItaliano } from '@/lib/giorno';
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
const mostrato = computed(() => (giorno.value ? giornoItaliano(props.modelValue) : 'gg/mm/aaaa'));
const conLaX = computed(() => props.svuotabile && !!giorno.value && !props.disabled);
/** Alto 36 pixel (`class="h-9 …"`): gli angoli del menu alto 36, come in `MenuFiltroSelect` con `altezzaMedia`. */
const alto36 = computed(() => /(^|\s)h-9(\s|$)/.test(String(attrs.class ?? '')));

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
const mesi = computed(() => MESI.map((label, i) => ({ value: String(i + 1), label }))
    .filter((m) => Number(m.value) === meseInVista.value || (!primaDelMinimo(annoInVista.value, Number(m.value)) && !dopoIlMassimo(annoInVista.value, Number(m.value)))));

const anni = computed(() => {
    const oggi = today('Europe/Rome').year;
    const primo = minimo.value?.year ?? Math.min(1990, massimo.value?.year ?? 1990);
    const ultimo = massimo.value?.year ?? Math.max(oggi + 10, primo + 10);
    const lista = Array.from({ length: Math.max(ultimo - primo + 1, 0) }, (_, i) => ultimo - i);
    if (!lista.includes(annoInVista.value)) lista.push(annoInVista.value);

    return lista.sort((a, b) => b - a).map((anno) => ({ value: String(anno), label: String(anno) }));
});

/** Il mese scelto dai menu, riportato dentro i limiti. */
function vaiA(anno: number, mese: number) {
    if (primaDelMinimo(anno, mese)) meseMostrato.value = minimo.value!.set({ day: 1 });
    else if (dopoIlMassimo(anno, mese)) meseMostrato.value = massimo.value!.set({ day: 1 });
    else meseMostrato.value = inVista.value.set({ year: anno, month: mese, day: 1 });
}

const idDeiMenu = useId();

function scegli(valore: DateValue | undefined) {
    const iso = giornoDelCalendario(valore);
    if (iso) emit('update:modelValue', iso);
    aperto.value = false;
}
</script>

<template>
    <span :class="cn('relative flex h-8 w-full min-w-0 text-xs', attrs.class as string | undefined)">
        <Popover v-model:open="aperto">
            <PopoverTrigger as-child>
                <button
                    :id="id"
                    type="button"
                    :disabled="disabled"
                    :aria-label="ariaLabel"
                    :data-testid="dataTestid"
                    :aria-expanded="aperto ? 'true' : 'false'"
                    :class="cn(
                        'flex h-full w-full min-w-0 items-center justify-between gap-1.5 border bg-card px-2.5 text-start tabular-nums transition-colors',
                        'focus:border-foreground focus:outline-none disabled:cursor-not-allowed disabled:opacity-60',
                        alto36 ? 'rounded-lg' : 'rounded-md',
                        aperto ? 'border-foreground' : 'border-border hover:border-border/80',
                        giorno ? 'font-medium text-foreground' : 'font-normal text-muted-foreground',
                    )"
                >
                    <span class="truncate">{{ mostrato }}</span>
                    <span class="inline-flex shrink-0 items-center gap-0.5 text-muted-foreground">
                        <!-- Il posto della «×», che sta sopra il pulsante: un pulsante non ne contiene un altro. -->
                        <span v-if="conLaX" class="size-[18px]" aria-hidden="true" />
                        <IconaDelCalendario class="size-3.5" aria-hidden="true" />
                    </span>
                </button>
            </PopoverTrigger>
            <PopoverContent
                class="w-auto rounded-lg border border-border bg-card p-0 text-foreground shadow-md"
                align="start"
                :side-offset="4"
                data-testid="calendario-del-giorno"
            >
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
                        <div class="flex min-w-0 flex-1 items-center justify-center gap-1">
                            <!-- Larghezze fisse: il calendario resta largo quanto la griglia dei giorni; «settembre» e l'anno ci stanno interi. -->
                            <div class="w-[6.75rem] shrink-0" data-testid="mese-del-calendario">
                                <MenuFiltroSelect
                                    :id="`${idDeiMenu}-mese`"
                                    :model-value="String(meseInVista)"
                                    :options="mesi"
                                    :searchable="false"
                                    :clearable="false"
                                    compatto
                                    aria-label="Mese"
                                    @update:model-value="(m: string | null) => m !== null && vaiA(annoInVista, Number(m))"
                                />
                            </div>
                            <div class="w-[4.75rem] shrink-0" data-testid="anno-del-calendario">
                                <MenuFiltroSelect
                                    :id="`${idDeiMenu}-anno`"
                                    :model-value="String(annoInVista)"
                                    :options="anni"
                                    :clearable="false"
                                    compatto
                                    aria-label="Anno"
                                    placeholder-ricerca="Cerca l'anno…"
                                    @update:model-value="(a: string | null) => a !== null && vaiA(Number(a), meseInVista)"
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
            class="absolute right-[26px] top-1/2 inline-flex size-[18px] -translate-y-1/2 items-center justify-center rounded text-muted-foreground hover:bg-muted hover:text-foreground focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            aria-label="Togli il giorno"
            title="Togli il giorno"
            :data-testid="dataTestid ? `${dataTestid}-togli` : undefined"
            @click="emit('update:modelValue', '')"
        >
            <X class="size-3" aria-hidden="true" />
        </button>
    </span>
</template>
