<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il campo di un giorno con la sua ora, al posto di quello del browser (`datetime-local`): la comunicazione programmata, l'inizio e la fine di un evento.
 * Il valore è `aaaa-mm-ggThh:mm`, o vuoto.
 *
 * - `min`: prima di quel momento non si sceglie. Per una comunicazione è adesso; per la fine di un evento è l'inizio. «Oggi» mette il momento di adesso,
 *   mai prima di `min`, e non c'è quando `min` è in un giorno che deve ancora venire.
 * - `proposta`: da dove parte il campo quando è vuoto. Il calendario si apre su quel mese, un'ora scelta per prima vale per quel giorno, e un giorno scelto
 *   per primo prende quell'ora. Non è un valore: finché non si sceglie niente il campo resta vuoto. Senza, si parte da `min` o da oggi, e dalle 09:00.
 * - `allinea`: con quale bordo del campo va in fila il riquadro, il destro (`end`) o il sinistro (`start`).
 *
 * Al telefono il riquadro è alto: se non ci sta né sotto né sopra il campo gli passa davanti, così ore, minuti e «Conferma» restano sullo schermo.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { CalendarDate, now, parseDate, today, type DateValue } from '@internationalized/date';
import { CalendarClock, ChevronDown, X } from 'lucide-vue-next';
import { Calendar } from '@/components/ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { meseBreve } from '@/lib/mesiBrevi';

const props = withDefaults(
    defineProps<{
        modelValue?: string | null;
        min?: string;
        proposta?: string;
        id?: string;
        placeholder?: string;
        errore?: boolean;
        disabled?: boolean;
        allinea?: 'start' | 'end';
    }>(),
    {
        modelValue: '',
        min: undefined,
        proposta: undefined,
        id: undefined,
        placeholder: 'Scegli data e ora…',
        errore: false,
        disabled: false,
        allinea: 'end',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

/** L'orologio dello studio, come in `CampoGiorno`: «oggi» non cambia con il fuso del computer. */
const FUSO = 'Europe/Rome';
const GIORNI_SETTIMANA = ['Dom', 'Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab'];
const ORE = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'));
const MINUTI_BASE = ['00', '05', '10', '15', '20', '25', '30', '35', '40', '45', '50', '55'];

interface DataOraScomposta {
    data: string;
    anno: number;
    mese: number;
    giorno: number;
    ora: number;
    minuto: number;
}

function scomponi(valore?: string | null): DataOraScomposta | null {
    if (!valore) return null;
    const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(valore.trim());
    if (!match) return null;
    const anno = Number(match[1]);
    const mese = Number(match[2]);
    const giorno = Number(match[3]);
    const ora = Number(match[4]);
    const minuto = Number(match[5]);
    if (mese < 1 || mese > 12 || giorno < 1 || giorno > 31 || ora > 23 || minuto > 59) {
        return null;
    }
    return {
        data: `${match[1]}-${match[2]}-${match[3]}`,
        anno,
        mese,
        giorno,
        ora,
        minuto,
    };
}

function componi(data: string, ora: number, minuto: number): string {
    return `${data}T${String(ora).padStart(2, '0')}:${String(minuto).padStart(2, '0')}`;
}

function prossimoSlotValido(base: DataOraScomposta): { data: string; ora: number; minuto: number } {
    const passo = Math.ceil(base.minuto / 5) * 5;
    if (passo < 60) {
        return { data: base.data, ora: base.ora, minuto: passo };
    }
    if (base.ora < 23) {
        return { data: base.data, ora: base.ora + 1, minuto: 0 };
    }
    try {
        const domani = parseDate(base.data).add({ days: 1 });
        return { data: domani.toString(), ora: 0, minuto: 0 };
    } catch {
        return { data: base.data, ora: 23, minuto: 55 };
    }
}

const aperto = ref(false);
const listaOreRef = ref<HTMLElement | null>(null);
const listaMinutiRef = ref<HTMLElement | null>(null);

const valoreCorrente = computed(() => scomponi(props.modelValue));
const minimoCorrente = computed(() => scomponi(props.min));
const propostaCorrente = computed(() => scomponi(props.proposta));

const dataSelezionata = computed<CalendarDate | undefined>(() => {
    if (!valoreCorrente.value) return undefined;
    try {
        return parseDate(valoreCorrente.value.data);
    } catch {
        return undefined;
    }
});

const dataMinima = computed<CalendarDate | undefined>(() => {
    if (!minimoCorrente.value) return undefined;
    try {
        return parseDate(minimoCorrente.value.data);
    } catch {
        return undefined;
    }
});

/** Il giorno su cui si apre il calendario di un campo vuoto; con un giorno già scelto, o senza una proposta, decide il calendario. */
const giornoDiPartenza = computed<CalendarDate | undefined>(() => {
    if (dataSelezionata.value || !propostaCorrente.value) return undefined;
    try {
        return parseDate(propostaCorrente.value.data);
    } catch {
        return undefined;
    }
});

const oraCorrente = computed(() => (valoreCorrente.value ? String(valoreCorrente.value.ora).padStart(2, '0') : '09'));
const minutoCorrente = computed(() => (valoreCorrente.value ? String(valoreCorrente.value.minuto).padStart(2, '0') : '00'));

const minutiDisponibili = computed(() => {
    const corrente = valoreCorrente.value ? String(valoreCorrente.value.minuto).padStart(2, '0') : null;
    if (corrente && !MINUTI_BASE.includes(corrente)) {
        return [...MINUTI_BASE, corrente].sort();
    }
    return MINUTI_BASE;
});

const etichettaFormattata = computed(() => {
    const v = valoreCorrente.value;
    if (!v) return '';
    const dt = new Date(v.anno, v.mese - 1, v.giorno);
    const giornoSett = GIORNI_SETTIMANA[dt.getDay()] ?? '';
    const mese = meseBreve(v.mese);
    return `${giornoSett} ${v.giorno} ${mese} ${v.anno} · ${String(v.ora).padStart(2, '0')}:${String(v.minuto).padStart(2, '0')}`;
});

const stessoGiornoDelMinimo = computed(() => {
    if (!minimoCorrente.value) return false;
    return dataDiBasePerOrario() === minimoCorrente.value.data;
});

function oraDisabilitata(hh: string): boolean {
    if (!stessoGiornoDelMinimo.value || !minimoCorrente.value) return false;
    return Number(hh) < minimoCorrente.value.ora;
}

function minutoDisabilitato(mm: string): boolean {
    if (!stessoGiornoDelMinimo.value || !minimoCorrente.value) return false;
    const oraAttiva = valoreCorrente.value?.ora ?? propostaCorrente.value?.ora ?? Number(oraCorrente.value);
    if (oraAttiva < minimoCorrente.value.ora) return true;
    if (oraAttiva === minimoCorrente.value.ora) {
        return Number(mm) < minimoCorrente.value.minuto;
    }
    return false;
}

function garantisciAlmenoMinimo(data: string, ora: number, minuto: number): string {
    const min = minimoCorrente.value;
    if (min && data === min.data && (ora < min.ora || (ora === min.ora && minuto < min.minuto))) {
        const slot = prossimoSlotValido(min);
        return componi(slot.data, slot.ora, slot.minuto);
    }
    return componi(data, ora, minuto);
}

function scegliGiorno(valore: DateValue | undefined) {
    if (!valore) return;
    const dataIso = valore.toString();
    const ora = valoreCorrente.value?.ora ?? propostaCorrente.value?.ora ?? 9;
    const minuto = valoreCorrente.value?.minuto ?? propostaCorrente.value?.minuto ?? 0;
    emit('update:modelValue', garantisciAlmenoMinimo(dataIso, ora, minuto));
}

function dataDiBasePerOrario(): string {
    if (valoreCorrente.value) return valoreCorrente.value.data;
    if (propostaCorrente.value) return propostaCorrente.value.data;
    if (minimoCorrente.value) return minimoCorrente.value.data;
    return today(FUSO).toString();
}

function scegliOra(hh: string) {
    if (oraDisabilitata(hh)) return;
    const data = dataDiBasePerOrario();
    const ora = Number(hh);
    const minuto = valoreCorrente.value?.minuto ?? propostaCorrente.value?.minuto ?? 0;
    emit('update:modelValue', garantisciAlmenoMinimo(data, ora, minuto));
}

function scegliMinuto(mm: string) {
    if (minutoDisabilitato(mm)) return;
    const data = dataDiBasePerOrario();
    const ora = valoreCorrente.value?.ora ?? propostaCorrente.value?.ora ?? (stessoGiornoDelMinimo.value && minimoCorrente.value ? minimoCorrente.value.ora : 9);
    const minuto = Number(mm);
    emit('update:modelValue', garantisciAlmenoMinimo(data, ora, minuto));
}

/** Oggi è un giorno che si può scegliere: il limite non è in un giorno che deve ancora venire. Si rilegge a ogni apertura. */
const oggiSiPuo = computed(() => !aperto.value || !minimoCorrente.value || minimoCorrente.value.data <= today(FUSO).toString());

function impostaOggi() {
    const adesso = scomponi(now(FUSO).toString()) as DataOraScomposta;
    const min = minimoCorrente.value;
    const base = min && componi(min.data, min.ora, min.minuto) > componi(adesso.data, adesso.ora, adesso.minuto) ? min : adesso;
    const slot = prossimoSlotValido(base);
    emit('update:modelValue', componi(slot.data, slot.ora, slot.minuto));
}

function pulisci() {
    emit('update:modelValue', '');
}

function conferma() {
    aperto.value = false;
}

watch(aperto, async (isOpen) => {
    if (!isOpen) return;
    await nextTick();
    // Con il campo vuoto la colonna delle ore si apre su quella che prenderà il giorno scelto: senza, il 09 acceso resterebbe più in basso, fuori vista.
    const primaOra = propostaCorrente.value?.ora ?? Math.max(9, stessoGiornoDelMinimo.value ? (minimoCorrente.value?.ora ?? 0) : 0);
    for (const container of [listaOreRef.value, listaMinutiRef.value]) {
        const selezionato =
            container?.querySelector<HTMLElement>('[data-selezionato="true"]') ??
            container?.querySelector<HTMLElement>(`[data-ora="${String(primaOra).padStart(2, '0')}"]`);
        if (selezionato && typeof selezionato.scrollIntoView === 'function') {
            selezionato.scrollIntoView({ block: 'center' });
        }
    }
});
</script>

<template>
    <div class="w-full" :data-min="min ?? ''">
        <Popover v-model:open="aperto">
            <PopoverTrigger as-child>
                <button
                    :id="id"
                    type="button"
                    :disabled="disabled"
                    data-azione="apri-data-ora"
                    :aria-expanded="aperto ? 'true' : 'false'"
                    class="flex h-9 w-full cursor-pointer items-center gap-2 rounded-lg border bg-card px-2.5 text-left text-[13px] transition-colors focus:outline-none disabled:cursor-not-allowed disabled:opacity-55"
                    :class="[
                        errore
                            ? 'border-red-500 dark:border-red-400'
                            : aperto
                              ? 'border-foreground ring-2 ring-foreground/10'
                              : 'border-border hover:border-foreground/30',
                    ]"
                >
                    <CalendarClock class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span
                        class="min-w-0 flex-1 truncate tabular-nums"
                        :class="etichettaFormattata ? 'font-medium text-foreground' : 'text-muted-foreground'"
                    >
                        {{ etichettaFormattata || placeholder }}
                    </span>
                    <span
                        v-if="etichettaFormattata && !disabled"
                        role="button"
                        tabindex="0"
                        data-azione="pulisci-campo"
                        aria-label="Svuota data e ora"
                        title="Svuota"
                        class="inline-flex size-5 shrink-0 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click.stop.prevent="pulisci"
                        @keydown.enter.stop.prevent="pulisci"
                        @keydown.space.stop.prevent="pulisci"
                    >
                        <X class="size-3.5" aria-hidden="true" />
                    </span>
                    <ChevronDown
                        v-else
                        class="size-3.5 shrink-0 text-muted-foreground transition-transform"
                        :class="aperto ? 'rotate-180' : ''"
                        aria-hidden="true"
                    />
                </button>
            </PopoverTrigger>

            <PopoverContent
                :align="allinea"
                :side-offset="6"
                :collision-padding="8"
                prioritize-position
                class="max-h-[calc(100dvh-1rem)] w-auto max-w-[calc(100vw-2rem)] overflow-x-hidden overflow-y-auto rounded-xl border border-border bg-card p-0 text-foreground shadow-lg"
            >
                <div class="flex flex-col sm:flex-row">
                    <!-- Calendario mensile in italiano (reka-ui) -->
                    <div class="p-1">
                        <Calendar
                            :model-value="dataSelezionata"
                            :min-value="dataMinima"
                            :default-placeholder="giornoDiPartenza"
                            locale="it-IT"
                            :week-starts-on="1"
                            class="p-2.5 tabular-nums [&_button]:cursor-pointer [&_header_div]:capitalize [&_[data-reka-calendar-heading]]:capitalize"
                            @update:model-value="scegliGiorno"
                        />
                    </div>

                    <!-- Colonne Ora / Minuti (Proposta A) -->
                    <div class="flex flex-col border-t border-border bg-muted/25 sm:w-[116px] sm:border-t-0 sm:border-l">
                        <div class="grid grid-cols-2 border-b border-border px-2 py-2 text-center text-[11px] font-semibold text-muted-foreground">
                            <span>Ora</span>
                            <span>Min</span>
                        </div>
                        <div class="grid h-[140px] grid-cols-2 overflow-hidden tabular-nums sm:h-[268px]">
                            <div ref="listaOreRef" class="flex flex-col gap-0.5 overflow-y-auto p-1.5">
                                <button
                                    v-for="hh in ORE"
                                    :key="hh"
                                    type="button"
                                    :data-ora="hh"
                                    :data-selezionato="valoreCorrente && oraCorrente === hh ? 'true' : 'false'"
                                    :disabled="oraDisabilitata(hh)"
                                    class="h-7 shrink-0 cursor-pointer rounded-md text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-30"
                                    :class="
                                        valoreCorrente && oraCorrente === hh
                                            ? 'bg-neutral-950 font-semibold text-white dark:bg-white dark:text-neutral-950'
                                            : 'text-foreground hover:bg-muted'
                                    "
                                    @click="scegliOra(hh)"
                                >
                                    {{ hh }}
                                </button>
                            </div>
                            <div ref="listaMinutiRef" class="flex flex-col gap-0.5 overflow-y-auto border-l border-border p-1.5">
                                <button
                                    v-for="mm in minutiDisponibili"
                                    :key="mm"
                                    type="button"
                                    :data-min="mm"
                                    :data-selezionato="valoreCorrente && minutoCorrente === mm ? 'true' : 'false'"
                                    :disabled="minutoDisabilitato(mm)"
                                    class="h-7 shrink-0 cursor-pointer rounded-md text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-30"
                                    :class="
                                        valoreCorrente && minutoCorrente === mm
                                            ? 'bg-neutral-950 font-semibold text-white dark:bg-white dark:text-neutral-950'
                                            : 'text-foreground hover:bg-muted'
                                    "
                                    @click="scegliMinuto(mm)"
                                >
                                    {{ mm }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Piede popover -->
                <div class="flex items-center justify-between gap-2 border-t border-border bg-muted/25 px-3 py-2">
                    <button
                        type="button"
                        data-azione="pulisci"
                        class="inline-flex h-7 cursor-pointer items-center rounded-md px-2 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click="pulisci"
                    >
                        Pulisci
                    </button>
                    <div class="flex items-center gap-1.5">
                        <button
                            v-if="oggiSiPuo"
                            type="button"
                            data-azione="oggi"
                            class="inline-flex h-7 cursor-pointer items-center rounded-md border border-border bg-card px-2.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                            @click="impostaOggi"
                        >
                            Oggi
                        </button>
                        <button
                            type="button"
                            data-azione="conferma"
                            class="inline-flex h-7 cursor-pointer items-center rounded-md bg-neutral-950 px-2.5 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            @click="conferma"
                        >
                            Conferma
                        </button>
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    </div>
</template>
