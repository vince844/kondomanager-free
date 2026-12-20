<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto dell'agenda dello studio (decisione 935): elenco, calendario (Coda 1055), nuovo evento, modifica, categorie (Coda 936).
 *
 * Testi a schema, una riga per voce: «Che cosa: come». Le regole delle linguette sono quelle di
 * `App\Services\Eventi\AgendaDelloStudio`, quelle di «Chi lo vede» di `RecurrenceService`: se una cambia lì, va cambiata
 * anche qui.
 */
import { computed } from 'vue';
import { Banknote, BookOpen, CalendarDays, CalendarPlus, CheckCheck, ChevronRight, Eye, History, List, Lock, MousePointerClick, Move, Palette, Repeat, Search, Star, Tags, Trash2, Users } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

const props = defineProps<{
    open: boolean;
    variante: 'elenco' | 'calendario' | 'nuovo' | 'modifica' | 'categorie';
}>();

defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

interface Voce {
    titolo: string;
    testo: string;
}

interface Blocco {
    chiave: string;
    icona: typeof Search;
    titolo: string;
    voci: Voce[];
}

const titolo = computed(() => {
    if (props.variante === 'nuovo') return 'Guida: nuovo evento';
    if (props.variante === 'modifica') return 'Guida: modifica evento';
    if (props.variante === 'calendario') return 'Guida: il calendario';
    if (props.variante === 'categorie') return 'Guida: le categorie dell’agenda';
    return 'Guida: l’agenda';
});

const descrizione = computed(() => {
    if (props.variante === 'categorie') return 'Raccolgono gli eventi dello stesso tipo, e nel calendario danno il colore.';
    return props.variante === 'elenco' || props.variante === 'calendario'
        ? 'Che cosa succede nei prossimi giorni, nei condomini dello studio.'
        : 'Che cosa serve, quando, e chi lo vedrà.';
});

const chiLoVede: Blocco = {
    chiave: 'chi-lo-vede',
    icona: Eye,
    titolo: 'Chi lo vede',
    voci: [
        { titolo: 'Nel portale:', testo: 'i condòmini dei condomini scelti.' },
        { titolo: 'Solo alle persone scelte:', testo: 'chi è indicato fra le persone, e nessun altro.' },
        { titolo: 'Solo lo studio:', testo: 'resta qui, il portale non lo mostra.' },
        { titolo: 'Da approvare:', testo: 'nel portale non si vede finché non è approvato.' },
    ],
};

const evento: Blocco = {
    chiave: 'evento',
    icona: CalendarPlus,
    titolo: 'L’evento',
    voci: [
        { titolo: 'Obbligatori:', testo: 'titolo, inizio, fine, categoria e almeno un condominio.' },
        { titolo: 'Categoria:', testo: 'se manca, «+ Nuova» la aggiunge senza uscire da qui.' },
        { titolo: 'Descrizione:', testo: 'la leggono anche i condòmini nel portale.' },
        { titolo: 'Note:', testo: 'restano allo studio.' },
    ],
};

const ripete: Blocco = {
    chiave: 'si-ripete',
    icona: Repeat,
    titolo: 'Si ripete',
    voci: [
        { titolo: 'Ogni:', testo: 'giorni, settimane, mesi o anni.' },
        { titolo: 'Nei giorni:', testo: 'per le settimane, uno o più.' },
        { titolo: 'Fino al:', testo: 'facoltativo; la frase sotto dice come si ripete.' },
    ],
};

const destinatari: Blocco = {
    chiave: 'destinatari',
    icona: Users,
    titolo: 'Destinatari',
    voci: [
        { titolo: 'Condomini:', testo: 'lo vedono i loro condòmini.' },
        { titolo: 'Persone:', testo: 'solo se è per qualcuno in particolare; prima si sceglie il condominio.' },
    ],
};

const viste: Blocco = {
    chiave: 'viste',
    icona: List,
    titolo: 'Elenco o calendario',
    voci: [
        { titolo: 'In alto a destra:', testo: 'gli stessi eventi, in fila o sul calendario.' },
        { titolo: 'Ricordata:', testo: 'la prossima volta si apre l’ultima che hai scelto, su questo dispositivo.' },
    ],
};

const calendario: Blocco[] = [
    {
        chiave: 'periodo',
        icona: CalendarDays,
        titolo: 'Il periodo',
        voci: [
            { titolo: 'Mese, settimana, giorno:', testo: 'sopra il calendario, a destra. Si apre sempre sul mese.' },
            { titolo: 'Frecce e «Oggi»:', testo: 'per andare avanti, indietro e tornare a oggi.' },
            { titolo: 'Il numero di un giorno:', testo: 'apre quel giorno.' },
            { titolo: '«+3 altri»:', testo: 'mostra gli eventi che nella casella non ci stanno.' },
        ],
    },
    {
        chiave: 'evento-calendario',
        icona: MousePointerClick,
        titolo: 'Un evento',
        voci: [
            { titolo: 'Un clic:', testo: 'apre il riquadro con i dettagli e le azioni: modifica, approva, elimina.' },
            { titolo: 'Colore:', testo: 'è la categoria; sotto il calendario c’è quale. Si cambia da «Categorie», in alto.' },
            { titolo: 'Bordo tratteggiato:', testo: 'è da approvare.' },
        ],
    },
    {
        chiave: 'sposta',
        icona: Move,
        titolo: 'Spostare e allungare',
        voci: [
            { titolo: 'Trascina:', testo: 'su un altro giorno tiene le sue ore; in settimana e giorno cambia anche l’ora.' },
            { titolo: 'Tira il bordo:', testo: 'in basso o a destra, per cambiare la fine.' },
            { titolo: '«Annulla»:', testo: 'nell’avviso in basso, per rimetterlo com’era.' },
            { titolo: 'Si ripete:', testo: 'chiede se spostare solo quella data o tutta la serie.' },
            { titolo: 'Non si spostano:', testo: 'le scadenze delle rate, dal piano rate, le sedute, dall’assemblea, e i compiti di «Da fare» rimandati con «Ricordamelo».' },
            { titolo: 'Sul telefono:', testo: 'si cambia da «Modifica».' },
        ],
    },
    {
        chiave: 'nuovo-dal-calendario',
        icona: CalendarPlus,
        titolo: 'Un evento nuovo',
        voci: [
            { titolo: 'Un clic su un giorno o su un’ora:', testo: 'propone «Nuovo evento» già su quel momento.' },
            { titolo: 'Trascinando su più ore o più giorni:', testo: 'anche l’inizio e la fine.' },
        ],
    },
    viste,
    chiLoVede,
];

const categorie: Blocco[] = [
    {
        chiave: 'categorie',
        icona: Tags,
        titolo: 'Le categorie',
        voci: [
            { titolo: 'Nuova categoria:', testo: 'un nome, una descrizione se serve, e un colore.' },
            { titolo: 'Anche da un evento:', testo: '«+ Nuova», accanto alla categoria.' },
            { titolo: '«3 in arrivo»:', testo: 'gli eventi dei prossimi 60 giorni; un clic li apre nell’agenda.' },
        ],
    },
    {
        chiave: 'colore',
        icona: Palette,
        titolo: 'Il colore',
        voci: [
            { titolo: 'Dove si vede:', testo: 'nel calendario, nella sua legenda e nei menu delle categorie.' },
            { titolo: 'Con il puntino:', testo: 'lo usa già un’altra categoria; si può usare lo stesso.' },
        ],
    },
    {
        chiave: 'di-serie',
        icona: Lock,
        titolo: 'Di serie',
        voci: [
            { titolo: 'Sono sette:', testo: 'il programma ci mette gli eventi che scrive da solo, come le rate e le sedute delle assemblee.' },
            { titolo: 'Si cambia solo il colore:', testo: 'il nome resta, e non si eliminano.' },
        ],
    },
    {
        chiave: 'eliminare',
        icona: Trash2,
        titolo: 'Eliminare una categoria',
        voci: [
            { titolo: 'Se ha degli eventi:', testo: 'chiede in quale altra metterli, poi la elimina.' },
            { titolo: 'Anche quelli passati:', testo: 'si spostano tutti, e non si può annullare.' },
        ],
    },
];

const blocchi = computed<Blocco[]>(() => {
    if (props.variante === 'categorie') return categorie;
    if (props.variante === 'calendario') return calendario;
    if (props.variante === 'elenco') {
        return [
            {
                chiave: 'elenco',
                icona: CalendarDays,
                titolo: 'L’elenco',
                voci: [
                    { titolo: 'Per giorno:', testo: 'dal più vicino; accanto al giorno, quanto manca.' },
                    { titolo: 'Tutto il giorno:', testo: 'un evento o una scadenza senza ora.' },
                    { titolo: 'Si ripete:', testo: 'ogni data della serie ha la sua riga.' },
                    { titolo: 'Le sedute delle assemblee:', testo: 'arrivano da sole, solo a chi vede le assemblee; si cambiano dall’assemblea.' },
                    { titolo: 'In fondo alla card:', testo: 'i condomìni e quante persone, un clic mostra i nomi; a destra categoria e come si ripete.' },
                    { titolo: 'Sul telefono:', testo: 'in fondo il condominio; «Dettagli» dice categoria, come si ripete, chi lo vede e il luogo dell’assemblea.' },
                ],
            },
            {
                chiave: 'card',
                icona: Star,
                titolo: 'Linguette e card',
                voci: [
                    { titolo: 'Linguette:', testo: 'i prossimi 60 giorni, entro 7, entro 30; una alla volta.' },
                    { titolo: 'Scaduti:', testo: 'gli ultimi 7 giorni, per vedere che cosa è passato; in giallo se ce ne sono.' },
                    { titolo: 'Card:', testo: 'le tre categorie con più eventi; un clic sceglie la categoria, un secondo la toglie.' },
                ],
            },
            {
                chiave: 'ricerca',
                icona: Search,
                titolo: 'Ricerca e filtri',
                voci: [
                    { titolo: 'Cerca:', testo: 'per titolo, mentre scrivi.' },
                    { titolo: 'Periodo:', testo: 'i prossimi 7 o 30 giorni, un mese, o le date che scegli.' },
                    { titolo: 'Categorie:', testo: 'una o più; si tolgono dalle etichette sotto la barra.' },
                ],
            },
            {
                chiave: 'rate',
                icona: Banknote,
                titolo: 'Le scadenze delle rate',
                voci: [
                    { titolo: 'Arrivano da sole:', testo: 'quando si approva un piano rate, una per condòmino.' },
                    { titolo: 'Una riga per rata:', testo: 'il numero delle persone, in fondo alla riga, apre il cassetto con chi deve pagarla e quanto.' },
                    { titolo: 'Ognuno vede la sua:', testo: 'nel portale ogni condòmino vede solo la propria.' },
                ],
            },
            viste,
            chiLoVede,
            // Le azioni in blocco (decisione 946): il blocco nuovo, in fondo.
            {
                chiave: 'insieme',
                icona: CheckCheck,
                titolo: 'Più eventi insieme',
                voci: [
                    { titolo: 'Seleziona:', testo: 'dalla casella di ogni card, o tutti quelli della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.' },
                    { titolo: 'Solo gli eventi singoli:', testo: 'le serie, le sedute delle assemblee e le scadenze delle rate non hanno la casella: si cambiano dalla loro card.' },
                    { titolo: 'Approva:', testo: 'c’è se almeno uno è da approvare.' },
                    { titolo: 'Elimina:', testo: 'con la conferma; spariscono dall’agenda e dal portale. Un compito rimandato con «Ricordamelo» perde solo il rinvio e torna in «Da fare».' },
                    { titolo: 'Dopo «Approva»:', testo: 'la selezione resta, per farne un’altra sugli stessi eventi.' },
                ],
            },
        ];
    }

    const moduli = [
        evento,
        ripete,
        destinatari,
        {
            ...chiLoVede,
            voci: [
                ...chiLoVede.voci.slice(0, 3),
                { titolo: 'Senza il permesso di pubblicare:', testo: 'un evento nuovo resta allo studio, uno che modifichi resta com’è.' },
            ],
        },
    ];
    if (props.variante === 'nuovo') return moduli;

    return [
        ...moduli,
        {
            chiave: 'serie',
            icona: History,
            titolo: 'Le serie',
            voci: [
                { titolo: 'Solo questo:', testo: 'cambia una data; le altre restano.' },
                { titolo: 'Tutta la serie:', testo: 'cambia ogni data.' },
            ],
        },
    ];
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" :data-guida="`${variante}-agenda-studio`">
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <BookOpen class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">{{ titolo }}</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">{{ descrizione }}</SheetDescription>
                </SheetHeader>

                <div class="space-y-6 text-sm text-foreground/85">
                    <section v-for="blocco in blocchi" :key="blocco.chiave" :data-sezione-guida="blocco.chiave">
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <component :is="blocco.icona" class="size-4" aria-hidden="true" />
                            {{ blocco.titolo }}
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li v-for="voce in blocco.voci" :key="voce.titolo" class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>{{ voce.titolo }}</strong> {{ voce.testo }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
