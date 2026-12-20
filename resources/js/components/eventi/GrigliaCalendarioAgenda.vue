<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La griglia del calendario dell'agenda, dal tablet in su (Coda 1055): mese, settimana e giorno.
 *
 * È FullCalendar (licenza MIT, il testo in `resources/licenze/`) senza i suoi temi: la libreria fa i conti, il trascinamento e l'allungamento; i colori, i bordi e i testi sono
 * classi nostre, date agli agganci `…Class`. Pesa, quindi la pagina la carica solo quando si apre il calendario.
 *
 * - Non decide niente: dice alla pagina che cosa è successo (`evento`, `nuovo`, `sposta`, `giorno`) e lei chiede al server.
 * - Un evento trascinato resta dove è stato lasciato; `annulla` lo rimette a posto se poi non si sposta.
 * - Riceve gli eventi di tutto il mese: passando alla settimana o a un altro giorno sono già qui.
 * - Le ore si leggono come sono scritte: la griglia lavora in UTC su testi senza fuso, e «adesso» è l'ora di chi guarda scritta allo stesso modo.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FullCalendar, { type CalendarOptions, type EventDisplayInfo } from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import interactionPlugin from '@fullcalendar/vue3/interaction';
import itLocale from '@fullcalendar/vue3/locales/it';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import '@fullcalendar/vue3/skeleton.css';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';
import { piuMinuti } from '@/lib/eventi/agenda';
import {
    doveFinisce,
    doveSiSposta,
    eDiTuttoIlGiorno,
    momentoNuovo,
    perLaGriglia,
    visibili,
    type ModoCalendario,
    type Momento,
    type PostoNellaGriglia,
    type RigaDelCalendario,
} from '@/lib/eventi/calendario';

const props = defineProps<{
    eventi: RigaDelCalendario[];
    modo: ModoCalendario;
    giorno: string;
    puoCreare: boolean;
    /** Una finestrella è aperta: il clic che la chiude non deve aprirne un'altra su un giorno vuoto. */
    occupata: boolean;
}>();

const emit = defineEmits<{
    (e: 'evento', riga: RigaDelCalendario, ancora: DOMRect): void;
    (e: 'nuovo', momento: Momento, ancora: DOMRect): void;
    (e: 'sposta', richiesta: { riga: RigaDelCalendario; momento: Momento; durata: boolean; annulla: () => void }): void;
    (e: 'giorno', giorno: string): void;
}>();

const calendario = ref<InstanceType<typeof FullCalendar> | null>(null);

const VISTE: Record<ModoCalendario, string> = { mese: 'dayGridMonth', settimana: 'timeGridWeek', giorno: 'timeGridDay' };

const due = (n: number) => String(n).padStart(2, '0');
function adesso(): string {
    const ora = new Date();
    return `${ora.getFullYear()}-${due(ora.getMonth() + 1)}-${due(ora.getDate())}T${due(ora.getHours())}:${due(ora.getMinutes())}:00`;
}

const rigaDi = (evento: { extendedProps: Record<string, unknown> }) => evento.extendedProps.riga as RigaDelCalendario;
const posto = (evento: { allDay: boolean; startStr: string; endStr: string }): PostoNellaGriglia => ({
    allDay: evento.allDay,
    start: evento.startStr,
    end: evento.endStr || undefined,
});

// ── Il clic su un posto vuoto ────────────────────────────────────────────────────────────────────────────────────────
// Se una finestrella era aperta quando si è premuto, quel clic serve a chiuderla.
let eraOccupata = false;
const ricordaSeOccupata = () => {
    eraOccupata = props.occupata;
};
onMounted(() => document.addEventListener('pointerdown', ricordaSeOccupata, true));
onBeforeUnmount(() => document.removeEventListener('pointerdown', ricordaSeOccupata, true));

/** Dove si è toccato: con il mouse o con il dito. */
function puntoDelClic(evento: UIEvent | null): DOMRect {
    const tocco = (evento as TouchEvent | null)?.changedTouches?.[0] ?? (evento as MouseEvent | null);
    return new DOMRect(tocco?.clientX ?? 0, tocco?.clientY ?? 0, 0, 0);
}

// Il posto scelto resta segnato finché la sua finestrella è aperta.
watch(
    () => props.occupata,
    (aperta) => {
        if (!aperta) calendario.value?.getApi().unselect();
    },
);

const MEZZORA = 30 * 60 * 1000;
const UN_GIORNO = 24 * 60 * 60 * 1000;

// ── Da che ora si comincia a vedere ──────────────────────────────────────────────────────────────────────────────────
// Le otto, o prima se un evento comincia prima. Si decide cambiando periodo: dopo uno spostamento la griglia non deve scorrere da sola.
function primaOraDaVedere(): string {
    const prima = visibili(props.eventi, props.modo, props.giorno).filter((riga) => !eDiTuttoIlGiorno(riga)).reduce((minima, riga) => (riga.ora < minima ? riga.ora : minima), '08:00');
    return `${piuMinuti(`${props.giorno}T${prima}`, prima === '00:00' ? 0 : -15).slice(11)}:00`;
}
const oraIniziale = ref(primaOraDaVedere());

// ── L'aspetto ────────────────────────────────────────────────────────────────────────────────────────────────────────
const classi = (...parti: Array<string | false | null | undefined>) => parti.filter(Boolean).join(' ');

/** Il bordo da cui si allunga un evento: si vede al passaggio del mouse; con il dito, dopo averlo tenuto premuto. */
const MANIGLIA_BASE = 'absolute z-10 opacity-0 transition-opacity group-hover:opacity-100';
const MANIGLIA_TOCCO = 'absolute z-10 size-2.5 rounded-full border-2 border-foreground bg-card';

const CROCETTA =
    '<svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';

const aspettoEvento = (info: EventDisplayInfo) => {
    const riga = rigaDi(info.event);
    return classi(
        'group relative cursor-pointer border text-xs outline-none focus-visible:ring-2 focus-visible:ring-foreground',
        coloreDellaCategoria(riga?.categoria).evento,
        riga && !riga.is_approved ? 'border-dashed border-current/50' : 'border-transparent',
        info.isDragging ? 'drop-shadow-md' : 'hover:brightness-[0.97] dark:hover:brightness-110',
        info.isSelected && 'ring-2 ring-foreground',
    );
};

const giornoSpento = (info: { dow?: number; isOther?: boolean }) => (info.dow === 0 || info.dow === 6 ? 'bg-muted/45 dark:bg-muted/25' : '');

const opzioni = computed<CalendarOptions>(() => ({
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
    locale: itLocale,
    timeZone: 'UTC',
    now: adesso,
    initialView: VISTE[props.modo],
    initialDate: props.giorno,
    firstDay: 1,
    headerToolbar: false,
    borderless: true,
    tableHeaderSticky: false,
    fixedWeekCount: false,
    height: props.modo === 'mese' ? 'auto' : 'min(760px, 78vh)',
    nowIndicator: true,

    // La griglia delle ore
    allDayText: 'Tutto il giorno',
    slotDuration: '00:30:00',
    snapDuration: '00:15:00',
    slotMinHeight: 22,
    scrollTime: oraIniziale.value,
    slotEventOverlap: false,
    eventMinHeight: 20,
    eventShortHeight: 34,
    slotHeaderFormat: { hour: '2-digit', minute: '2-digit', hour12: false },

    // Gli eventi
    events: props.eventi.map(perLaGriglia),
    eventDisplay: 'block',
    eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
    displayEventEnd: props.modo !== 'mese',
    nextDayThreshold: '06:00:00',
    dayMaxEventRows: props.modo === 'mese' ? 4 : 5,
    moreLinkText: (n: number) => (n === 1 ? '+1 altro' : `+${n} altri`),
    moreLinkHint: (n: number) => (n === 1 ? 'Mostra un altro evento' : `Mostra altri ${n} eventi`),
    closeHint: 'Chiudi',
    popoverFormat: { weekday: 'long', day: 'numeric', month: 'long' },
    navLinkHint: (data: string) => `Apri ${data}`,
    navLinks: true,
    navLinkDayClick: (data: Date) => emit('giorno', calendario.value!.getApi().formatIso(data, true)),

    // Trascinare, allungare, scegliere
    eventResizableFromStart: false,
    longPressDelay: 350,
    dragRevertDuration: 200,
    selectable: props.puoCreare,
    selectMirror: true,
    unselectAuto: true,
    unselectCancel: '[data-scheda-calendario]',

    eventClick: (info) => {
        info.jsEvent.preventDefault();
        emit('evento', rigaDi(info.event), info.el.getBoundingClientRect());
    },
    eventDrop: (info) => {
        const riga = rigaDi(info.event);
        emit('sposta', { riga, momento: doveSiSposta(riga, posto(info.oldEvent), posto(info.event)), durata: false, annulla: info.revert });
    },
    eventResize: (info) => {
        const riga = rigaDi(info.event);
        emit('sposta', { riga, momento: doveFinisce(riga, posto(info.event)), durata: true, annulla: info.revert });
    },
    dateClick: (info) => {
        if (!props.puoCreare || eraOccupata) return;
        emit('nuovo', momentoNuovo({ allDay: info.allDay, start: info.dateStr }, props.modo), puntoDelClic(info.jsEvent));
    },
    select: (info) => {
        // Un clic solo è già di `dateClick`: qui interessano più giorni, o più di mezz'ora.
        const ampiezza = info.end.getTime() - info.start.getTime();
        if (eraOccupata) {
            calendario.value?.getApi().unselect();
            return;
        }
        if (ampiezza <= (info.allDay ? UN_GIORNO : MEZZORA)) return;
        emit('nuovo', momentoNuovo({ allDay: info.allDay, start: info.startStr, end: info.endStr }, props.modo), puntoDelClic(info.jsEvent));
    },

    // ── Le classi ────────────────────────────────────────────────────────────────────────────────────────────────────
    class: 'text-foreground',
    viewClass: 'bg-card',
    tableHeaderClass: 'bg-card',
    dayHeaderRowClass: 'border border-border',
    dayHeaderClass: (info) => classi(info.inPopover ? 'border-b border-border' : 'border border-border'),
    dayHeaderAlign: 'start',
    dayHeaderInnerClass: (info) => (info.inPopover ? 'px-3 py-2 text-xs font-semibold text-foreground' : classi('inline-flex items-center gap-1 px-2.5 text-xs font-medium text-muted-foreground', props.modo === 'mese' ? 'py-2' : 'py-1.5')),
    dayHeaderDividerClass: 'border-b border-border',
    dayRowClass: 'border border-border',
    dayCellClass: (info) => classi(info.inPopover ? '' : 'border border-border', !info.inPopover && giornoSpento(info)),
    dayCellTopClass: 'flex justify-start px-1.5 pt-1.5',
    dayCellTopInnerClass: (info) =>
        classi(
            'inline-flex h-6 min-w-6 items-center justify-center rounded-md px-1 text-xs font-semibold tabular-nums',
            info.isToday
                ? 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950'
                : info.isOther
                  ? 'text-muted-foreground/60'
                  : 'text-foreground hover:bg-muted',
        ),
    dayCellInnerClass: (info) => (info.inPopover ? 'p-2' : props.modo === 'mese' ? 'min-h-[118px]' : ''),
    dayCellBottomClass: 'min-h-1.5',
    monthStartFormat: { day: 'numeric' },
    highlightClass: 'bg-foreground/[0.07]',
    navLinkClass: 'cursor-pointer outline-none focus-visible:ring-2 focus-visible:ring-foreground',

    slotHeaderRowClass: 'border border-border',
    slotHeaderClass: 'flex justify-end border-0',
    slotHeaderInnerClass: 'relative -top-2 px-2 text-xs text-muted-foreground tabular-nums',
    slotHeaderDividerClass: 'border-e border-border',
    slotLaneClass: (info) => classi('border', info.isMinor ? 'border-dotted border-border/50' : 'border-border'),
    dayLaneClass: (info) => classi('border border-border', giornoSpento(info)),
    dayLaneInnerClass: (info) => (info.isStack ? 'm-1' : 'mx-1'),
    allDayHeaderClass: 'flex items-start justify-end',
    allDayHeaderInnerClass: 'px-2 py-1.5 text-end text-xs leading-tight whitespace-pre-line text-muted-foreground',
    allDayDividerClass: 'border-b border-border',
    nowIndicatorLineClass: 'border-t-2 border-red-500',
    nowIndicatorDotClass: '-ms-1 -mt-[3px] size-2 rounded-full bg-red-500',

    eventClass: aspettoEvento,
    rowEventClass: (info) => classi('mb-[3px]', info.isStart && 'ms-1 rounded-s-[5px]', info.isEnd && 'me-1 rounded-e-[5px]'),
    rowEventInnerClass: 'flex items-center gap-1.5 px-1.5 py-px leading-[18px]',
    rowEventTimeClass: 'shrink-0 font-semibold tabular-nums',
    rowEventTitleClass: 'truncate',
    rowEventAfterClass: (info) =>
        classi(
            info.isEndResizable &&
                (info.isSelected ? `${MANIGLIA_TOCCO} -end-1.5 top-1/2 -translate-y-1/2` : `${MANIGLIA_BASE} inset-y-0 end-0 w-1.5 rounded-e-[5px] bg-current/25`),
        ),
    columnEventClass: (info) => classi('overflow-hidden ring-1 ring-card', info.isStart && 'rounded-t-md', info.isEnd && 'rounded-b-md'),
    columnEventInnerClass: (info) => classi('flex h-full px-1.5 leading-4', info.isShort ? 'flex-row items-center gap-1.5' : 'flex-col py-1'),
    columnEventTimeClass: 'shrink-0 font-semibold tabular-nums',
    columnEventTitleClass: (info) => (info.isShort ? 'truncate' : 'overflow-hidden break-words'),
    columnEventAfterClass: (info) =>
        classi(
            info.isEndResizable &&
                (info.isSelected ? `${MANIGLIA_TOCCO} -bottom-1.5 start-1/2 -translate-x-1/2` : `${MANIGLIA_BASE} inset-x-0 bottom-0 h-1.5 bg-current/25`),
        ),

    moreLinkClass: 'cursor-pointer outline-none focus-visible:ring-2 focus-visible:ring-foreground',
    rowMoreLinkClass: 'mx-1 rounded-[5px] hover:bg-muted',
    rowMoreLinkInnerClass: 'px-1.5 py-px text-xs leading-[18px] font-semibold text-muted-foreground',
    columnMoreLinkClass: 'rounded-md border border-border bg-card',
    columnMoreLinkInnerClass: 'p-1 text-xs font-semibold text-muted-foreground',
    popoverClass: 'min-w-[260px] rounded-xl border border-border bg-card text-foreground shadow-lg',
    popoverCloseContent: { html: CROCETTA },
    popoverCloseClass: 'absolute end-2 top-2 inline-flex size-5 cursor-pointer items-center justify-center rounded text-muted-foreground hover:bg-muted hover:text-foreground',
}));

watch(
    () => [props.modo, props.giorno] as const,
    ([modo, giorno]) => {
        oraIniziale.value = primaOraDaVedere();
        calendario.value?.getApi().changeView(VISTE[modo], giorno);
    },
);
</script>

<template>
    <div data-griglia-calendario :data-modo="modo" class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
        <FullCalendar ref="calendario" :options="opzioni">
            <!-- «Lun», e nella settimana il numero: quello di oggi nel quadrato nero, come nel mese -->
            <template #dayHeaderContent="info">
                <span class="inline-block first-letter:uppercase">{{ info.inPopover ? info.text : info.weekdayText }}</span>
                <span
                    v-if="!info.inPopover && modo !== 'mese'"
                    class="inline-flex h-6 min-w-6 items-center justify-center rounded-md px-1 font-semibold tabular-nums"
                    :class="info.isToday ? 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950' : 'text-foreground'"
                >
                    {{ info.dayNumberText }}
                </span>
            </template>
        </FullCalendar>
    </div>
</template>
