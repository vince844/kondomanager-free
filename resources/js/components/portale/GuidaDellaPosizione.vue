<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della pagina della posizione, a schede (1.13.0-beta.6, decisione 1630): una scheda per argomento e, in ogni scheda, le voci come schemi.
 * Ogni voce dice a che cosa serve, ha una riga per caso con l'esempio e, dove serve, quando conta; alcune hanno un piccolo disegno (le tre cifre, il
 * bollettino, il conto del credito, i passi della segnalazione, i due bonifici). L'esempio è quello delle bozze del bollettino: Tobia Cecchino,
 * interni 1B e 1C, cinque rate scadute su due gestioni.
 *
 * I testi stanno in `lang/<lingua>/portale.php`, sotto `guida.posizione`; i nomi delle parti della pagina si leggono dalle chiavi della pagina stessa,
 * così la guida usa le sue stesse parole. I colori vengono dagli aiuti del portale: niente viola (decisione 1515) e nessun colore scritto qui.
 * Gli importi sono centesimi interi, scritti con `euro()`.
 */
import { type Component } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import {
    ArrowRight,
    BarChart3,
    Building2,
    Calculator,
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    Check,
    CreditCard,
    Equal,
    HandCoins,
    HelpCircle,
    History,
    Info,
    Landmark,
    ListChecks,
    Minus,
    PiggyBank,
    Printer,
    Receipt,
    Send,
    Split,
    UserRound,
    Wallet,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { classiArcoVersamentoParziale, classiDelCerchioLegenda, classiDelTonoDelDaFare, type TonoDelDaFare } from '@/lib/portale/casa';
import { classiDelTono } from '@/lib/portale/posizione';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';
import type { StatoRata } from '@/types/portale';

const props = defineProps<{
    open: boolean;
    /** Chi ha più palazzi legge anche la voce del menu dei palazzi, nella scheda delle cifre. */
    piuPalazzi?: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { euro } = useCurrencyFormatter();

const G = 'portale.guida.posizione';

// Il caso delle bozze (decisione 1630), in centesimi interi: € 521,11 da pagare, € 96,25 scaduti in 5 rate. Del 1C la situazione a inizio gestione
// (€ 50,00) e la rata 1 (€ 44,95) e la A1 (€ 0,95); del 1B la A2 (€ 0,01) e la A5 (€ 0,34). Sono tutte dell'ordinaria, anche gli addebiti
// individuali: è un altro piano, non un'altra gestione. Gli altri € 424,86 sono il conguaglio di un passaggio, senza un giorno di scadenza. Poi il
// credito di € 30,00 o di € 120,00 sull'ordinaria, i lavori del tetto a parte (€ 80,00), il credito degli anni prima (€ 17,00) e il versamento in
// parte col credito (€ 50,00).
const TOBIA = {
    totale: 52111,
    conguaglio: 42486,
    scaduto: 9625,
    verifica: 9495,
    addebiti: 130,
    interno_c: 9590,
    interno_b: 35,
    poco: 3000,
    versare: 6625,
    resto: 2000,
    credito: 12000,
    netto: 2375,
    tetto: 8000,
    diciassette: 1700,
    cinquanta: 5000,
    zero: 0,
} as const;
type Importo = keyof typeof TOBIA;

const IBAN_DEL_PALAZZO = 'IT60 X054 2811 1010 0000 0123 456';
const IBAN_DEL_TETTO = 'IT02 L030 6909 6061 0000 0012 345';
const ANNO = '2026';
const PRIMA_SCADENZA = '05/01/2026';
const SCADENZA_DEL_TETTO = '05/01/2027';

/** Gli importi di una frase, già scritti in euro, con il nome del loro segnaposto. */
function importi(...nomi: Importo[]): Record<string, string> {
    return Object.fromEntries(nomi.map((nome) => [nome, euro(TOBIA[nome])]));
}

/** `trans` senza segnaposto quando la frase non ne ha. */
function testo(chiave: string, valori?: Record<string, string>): string {
    return valori ? trans(chiave, valori) : trans(chiave);
}

type Schema = 'cifre' | 'bollettino' | 'passi' | 'conto' | 'due_bonifici';

interface Caso {
    chiave: string;
    valori?: Record<string, string>;
    /** Le righe della linea: il punto come sulla pagina, e il nome dagli stati della rata. */
    punto?: StatoRata;
}

interface Voce {
    chiave: string;
    /** La chiave intera del titolo: quella della pagina quando la voce porta il nome di una sua parte. */
    titolo: string;
    valoriDelTitolo?: Record<string, string>;
    icona: Component;
    tono: TonoDelDaFare;
    casi?: Caso[];
    conta?: boolean;
    valoriDellaConta?: Record<string, string>;
    schema?: Schema;
    soloConPiuPalazzi?: boolean;
}

type ChiaveDellaScheda = 'cifre' | 'pagare' | 'credito' | 'a_parte' | 'rate' | 'versamenti';

interface Scheda {
    chiave: ChiaveDellaScheda;
    /** Il disegno in testa alla scheda, prima delle voci. */
    schema?: Schema;
    voci: Voce[];
}

// Sei schede su una riga: le domande stanno in fondo alla scheda più vicina (i palazzi nelle cifre, «manca qualcosa» nei versamenti).
const SCHEDE: Scheda[] = [
    {
        chiave: 'cifre',
        schema: 'cifre',
        voci: [
            {
                chiave: 'resta',
                titolo: 'portale.posizione.cifre.da_pagare',
                icona: Wallet,
                tono: 'attenzione',
                casi: [
                    { chiave: 'scaduto', valori: importi('totale', 'scaduto') },
                    { chiave: 'prossima' },
                    { chiave: 'conguaglio', valori: importi('totale', 'conguaglio') },
                    { chiave: 'niente', valori: importi('zero') },
                ],
                conta: true,
            },
            {
                chiave: 'credito',
                titolo: 'portale.posizione.cifre.credito',
                icona: PiggyBank,
                tono: 'positivo',
                casi: [
                    { chiave: 'netto', valori: importi('credito', 'netto') },
                    { chiave: 'in_parte', valori: importi('poco', 'scaduto') },
                    { chiave: 'da_usare' },
                    { chiave: 'niente', valori: importi('zero') },
                ],
                conta: true,
                valoriDellaConta: importi('credito', 'scaduto'),
            },
            {
                chiave: 'versato',
                titolo: 'portale.posizione.cifre.versato',
                valoriDelTitolo: { anno: ANNO },
                icona: Receipt,
                tono: 'neutro',
                casi: [{ chiave: 'segnalato' }, { chiave: 'compensazione' }],
            },
            {
                chiave: 'palazzi',
                titolo: `${G}.cifre.palazzi.titolo`,
                icona: Building2,
                tono: 'neutro',
                casi: [{ chiave: 'cifre' }, { chiave: 'credito' }],
                soloConPiuPalazzi: true,
            },
        ],
    },
    {
        chiave: 'pagare',
        voci: [
            {
                chiave: 'bollettino',
                titolo: 'portale.posizione.da_pagare_adesso.titolo',
                icona: CreditCard,
                tono: 'attenzione',
                schema: 'bollettino',
                casi: [
                    { chiave: 'cifra', valori: importi('scaduto') },
                    { chiave: 'entro' },
                    { chiave: 'dati' },
                    { chiave: 'causale' },
                    { chiave: 'vuoto' },
                ],
                conta: true,
            },
            {
                chiave: 'righe',
                titolo: 'portale.posizione.da_pagare_adesso.che_cosa_paghi',
                icona: ListChecks,
                tono: 'neutro',
                casi: [{ chiave: 'unita', valori: importi('interno_c', 'interno_b') }, { chiave: 'tante' }, { chiave: 'conto' }, { chiave: 'poi' }],
            },
            {
                chiave: 'segnala',
                titolo: 'portale.bonifico.titolo',
                icona: Send,
                tono: 'informazione',
                schema: 'passi',
                casi: [
                    { chiave: 'finestra' },
                    { chiave: 'spunte' },
                    { chiave: 'una' },
                    { chiave: 'dopo', valori: importi('verifica', 'addebiti') },
                    { chiave: 'tutte', valori: importi('zero') },
                    { chiave: 'rivedere' },
                ],
                conta: true,
            },
        ],
    },
    {
        chiave: 'credito',
        voci: [
            {
                chiave: 'gestione',
                titolo: `${G}.credito.gestione.titolo`,
                icona: PiggyBank,
                tono: 'positivo',
                casi: [
                    { chiave: 'poco', valori: importi('poco', 'resto') },
                    { chiave: 'tanto', valori: importi('credito', 'scaduto') },
                ],
            },
            {
                chiave: 'conto',
                titolo: `${G}.credito.conto.titolo`,
                icona: Calculator,
                tono: 'positivo',
                schema: 'conto',
                casi: [{ chiave: 'parte', valori: importi('poco', 'versare', 'scaduto') }, { chiave: 'tutte' }, { chiave: 'coperta' }],
            },
            {
                chiave: 'richiesta',
                titolo: 'portale.bonifico.chiedi_il_credito',
                icona: HandCoins,
                tono: 'informazione',
                casi: [{ chiave: 'finestra' }, { chiave: 'attesa' }, { chiave: 'fatto' }, { chiave: 'no' }],
            },
            {
                chiave: 'studio',
                titolo: `${G}.credito.studio.titolo`,
                icona: Landmark,
                tono: 'neutro',
                casi: [{ chiave: 'cifra', valori: importi('scaduto', 'poco') }, { chiave: 'frase' }],
            },
            {
                chiave: 'prima',
                titolo: `${G}.credito.prima.titolo`,
                icona: History,
                tono: 'neutro',
                casi: [
                    { chiave: 'parte', valori: importi('diciassette') },
                    { chiave: 'tutta', valori: importi('zero') },
                ],
            },
        ],
    },
    {
        chiave: 'a_parte',
        schema: 'due_bonifici',
        voci: [
            {
                chiave: 'modulo',
                titolo: `${G}.a_parte.modulo.titolo`,
                icona: Split,
                tono: 'neutro',
                casi: [
                    { chiave: 'dove' },
                    { chiave: 'conto', valori: { iban: IBAN_DEL_TETTO } },
                    { chiave: 'causale' },
                    { chiave: 'cifra', valori: importi('tetto', 'scaduto') },
                ],
                conta: true,
            },
            {
                chiave: 'scadenze',
                titolo: `${G}.a_parte.scadenze.titolo`,
                icona: CalendarClock,
                tono: 'neutro',
                casi: [{ chiave: 'insieme' }, { chiave: 'sola', valori: importi('tetto') }],
            },
        ],
    },
    {
        chiave: 'rate',
        voci: [
            {
                chiave: 'linea',
                titolo: 'portale.posizione.scadenze.titolo',
                icona: CalendarClock,
                tono: 'neutro',
                casi: [
                    { chiave: 'pagata', punto: 'pagata' },
                    { chiave: 'parziale', punto: 'parziale' },
                    { chiave: 'scaduta', punto: 'scaduta' },
                    { chiave: 'da_pagare', punto: 'da_pagare' },
                    { chiave: 'non_emessa', punto: 'non_emessa' },
                ],
                conta: true,
            },
            {
                chiave: 'giorno',
                titolo: `${G}.rate.giorno.titolo`,
                icona: CalendarDays,
                tono: 'neutro',
                casi: [{ chiave: 'testa', valori: importi('addebiti') }, { chiave: 'righe' }, { chiave: 'frecce' }],
            },
            {
                chiave: 'tutte',
                titolo: 'portale.rate.tutte_titolo',
                icona: CalendarCheck,
                tono: 'neutro',
                casi: [{ chiave: 'segnala' }, { chiave: 'credito' }, { chiave: 'rivedi' }, { chiave: 'dettaglio' }, { chiave: 'quote' }],
                conta: true,
            },
        ],
    },
    {
        chiave: 'versamenti',
        voci: [
            {
                chiave: 'elenco',
                titolo: 'portale.versamenti.titolo',
                icona: Receipt,
                tono: 'positivo',
                casi: [
                    { chiave: 'bonifico' },
                    { chiave: 'acconto' },
                    { chiave: 'misto', valori: importi('cinquanta') },
                    { chiave: 'compensazione' },
                    { chiave: 'ricevuta' },
                ],
            },
            { chiave: 'mesi', titolo: 'portale.mesi.titolo', icona: BarChart3, tono: 'neutro' },
            { chiave: 'estratto', titolo: 'portale.posizione.stampa', icona: Printer, tono: 'neutro' },
            {
                chiave: 'manca',
                titolo: `${G}.versamenti.manca.titolo`,
                icona: HelpCircle,
                tono: 'neutro',
                casi: [{ chiave: 'segnalato' }, { chiave: 'non_segnalato' }, { chiave: 'altro' }],
            },
        ],
    },
];

const vociDellaScheda = (scheda: Scheda): Voce[] => scheda.voci.filter((voce) => !voce.soloConPiuPalazzi || props.piuPalazzi);

const radice = (scheda: Scheda, voce: Voce) => `${G}.${scheda.chiave}.${voce.chiave}`;

// Il nome del caso: per le righe della linea è lo stato della rata, come sulla pagina; per le altre la riga sua.
const nomeDelCaso = (scheda: Scheda, voce: Voce, caso: Caso) =>
    caso.punto ? trans(`portale.stati.${caso.punto}`) : testo(`${radice(scheda, voce)}.casi.${caso.chiave}.caso`, caso.valori);
const esempioDelCaso = (scheda: Scheda, voce: Voce, caso: Caso) =>
    testo(`${radice(scheda, voce)}.casi.${caso.chiave}${caso.punto ? '' : '.esempio'}`, caso.valori);

// I dati del bollettino di Tobia, nell'ordine della pagina: beneficiario, IBAN, importo, causale.
const datiDelBollettino = (): { chiave: string; etichetta: string; valore: string }[] => [
    {
        chiave: 'beneficiario',
        etichetta: trans('portale.bonifico.beneficiario'),
        valore: trans('portale.guida.posizione.pagare.esempio_beneficiario'),
    },
    { chiave: 'iban', etichetta: trans('portale.come_pagare.iban'), valore: IBAN_DEL_PALAZZO },
    { chiave: 'importo', etichetta: trans('portale.bonifico.importo'), valore: euro(TOBIA.scaduto) },
    { chiave: 'causale', etichetta: trans('portale.come_pagare.causale'), valore: trans('portale.guida.posizione.pagare.esempio_causale') },
];

const RIQUADRO = 'min-w-0 rounded-lg border border-border bg-card px-3 py-2.5';
const CIFRA = 'mt-1 text-base leading-tight font-bold tracking-tight text-foreground tabular-nums';
const PEZZO_DEL_CONTO = 'inline-flex items-center gap-1.5 rounded-md border px-2 py-1';
const PASSO = 'inline-flex items-center rounded-md border border-border bg-card px-2 py-1 font-medium text-foreground';
const PULSANTE_FINTO =
    'inline-flex h-[26px] items-center rounded-lg border border-neutral-300 bg-card px-2.5 font-medium text-foreground shadow-2xs dark:border-neutral-700 dark:bg-neutral-800';
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-guida="posizione" class="w-full overflow-y-auto p-0 sm:max-w-[560px] [&>button]:hidden">
            <div class="px-4 py-5 sm:px-6">
                <SheetHeader class="mb-4 p-0 text-left">
                    <div class="flex items-center justify-between gap-3">
                        <SheetTitle class="text-foreground text-[17px] font-bold tracking-tight">
                            {{ trans('portale.guida.posizione.titolo') }}
                        </SheetTitle>
                        <button
                            type="button"
                            class="bg-card text-foreground hover:bg-muted/60 inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 px-2.5 text-xs font-medium shadow-2xs transition-colors dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            @click="emit('update:open', false)"
                        >
                            {{ trans('portale.guida.chiudi') }}
                        </button>
                    </div>
                    <SheetDescription class="text-muted-foreground mt-1.5 text-[13px]">
                        {{ trans('portale.guida.posizione.descrizione') }}
                    </SheetDescription>
                </SheetHeader>

                <!-- La persona degli esempi, una volta sola per tutte le schede. -->
                <p
                    data-campo="esempio"
                    class="border-border bg-muted/40 text-foreground mb-4 flex items-start gap-2 rounded-lg border px-3 py-2 text-[13px]"
                >
                    <UserRound class="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>{{ trans('portale.guida.posizione.esempio', importi('totale', 'scaduto')) }}</span>
                </p>

                <Tabs default-value="cifre">
                    <!-- Sei schede su una riga a 560 px; sul telefono la barra scorre di lato e sfuma dove continua. -->
                    <TabsList
                        v-sfuma-ai-bordi
                        :aria-label="trans('portale.guida.posizione.schede.etichetta')"
                        class="mb-4 flex h-auto w-full [scrollbar-width:none] justify-start overflow-x-auto [&::-webkit-scrollbar]:hidden"
                    >
                        <TabsTrigger
                            v-for="scheda in SCHEDE"
                            :key="scheda.chiave"
                            :value="scheda.chiave"
                            :data-linguetta="scheda.chiave"
                            class="shrink-0 grow cursor-pointer px-2.5 text-[13px]"
                        >
                            {{ trans(`portale.guida.posizione.schede.${scheda.chiave}`) }}
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent
                        v-for="scheda in SCHEDE"
                        :key="scheda.chiave"
                        :value="scheda.chiave"
                        :data-scheda="scheda.chiave"
                        class="mt-0 space-y-3"
                    >
                        <!-- Le tre cifre in testa alla pagina, con i numeri di Tobia. -->
                        <div v-if="scheda.schema === 'cifre'" data-schema="cifre" class="grid gap-2 sm:grid-cols-3">
                            <div data-cifra="da_pagare" :class="RIQUADRO">
                                <div class="text-muted-foreground text-xs font-medium">{{ trans('portale.posizione.cifre.da_pagare') }}</div>
                                <div :class="CIFRA">{{ euro(TOBIA.totale) }}</div>
                                <div class="text-muted-foreground mt-0.5 text-xs">
                                    {{ trans('portale.posizione.cifre.scaduto_di_cui') }}
                                    <span :class="['font-medium', classiDelTono('critico')]">{{
                                        trans('portale.posizione.cifre.scaduto_importo', { importo: euro(TOBIA.scaduto) })
                                    }}</span>
                                </div>
                            </div>
                            <div data-cifra="credito" :class="RIQUADRO">
                                <div class="text-muted-foreground text-xs font-medium">{{ trans('portale.posizione.cifre.credito') }}</div>
                                <div :class="[CIFRA, 'text-muted-foreground']">{{ euro(TOBIA.zero) }}</div>
                                <div class="text-muted-foreground mt-0.5 text-xs">{{ trans('portale.posizione.cifre.credito_niente') }}</div>
                            </div>
                            <div data-cifra="versato" :class="RIQUADRO">
                                <div class="text-muted-foreground text-xs font-medium">
                                    {{ trans('portale.posizione.cifre.versato', { anno: ANNO }) }}
                                </div>
                                <div class="text-muted-foreground mt-1 text-xs">{{ trans('portale.guida.posizione.cifre.schema_versato') }}</div>
                            </div>
                        </div>

                        <!-- Il bonifico del palazzo e quello della gestione a parte, affiancati: due cifre, due conti. -->
                        <div v-if="scheda.schema === 'due_bonifici'" data-schema="due_bonifici" class="grid gap-2 sm:grid-cols-2">
                            <div data-bonifico="palazzo" :class="RIQUADRO">
                                <div class="text-foreground text-xs font-semibold">{{ trans('portale.bonifico.modulo_palazzo') }}</div>
                                <div :class="CIFRA">{{ euro(TOBIA.scaduto) }}</div>
                                <div class="text-muted-foreground mt-0.5 text-xs [overflow-wrap:anywhere]">{{ IBAN_DEL_PALAZZO }}</div>
                            </div>
                            <div data-bonifico="a_parte" :class="RIQUADRO">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-foreground text-xs font-semibold">{{
                                        trans('portale.bonifico.modulo_gestione', { gestione: trans('portale.guida.posizione.a_parte.gestione') })
                                    }}</span>
                                    <BadgeElenco tono="grigio">{{ trans('portale.bonifico.a_parte') }}</BadgeElenco>
                                </div>
                                <div :class="CIFRA">{{ euro(TOBIA.tetto) }}</div>
                                <div class="text-muted-foreground mt-0.5 text-xs">
                                    {{ trans('portale.bonifico.etichetta_entro', { giorno: SCADENZA_DEL_TETTO }) }}
                                </div>
                                <div class="text-muted-foreground text-xs [overflow-wrap:anywhere]">{{ IBAN_DEL_TETTO }}</div>
                            </div>
                        </div>

                        <section
                            v-for="voce in vociDellaScheda(scheda)"
                            :key="voce.chiave"
                            :data-voce="voce.chiave"
                            class="border-border bg-card rounded-xl border p-4"
                        >
                            <h3 class="text-foreground flex items-center gap-2.5 text-sm font-semibold">
                                <span
                                    :class="['flex size-7 shrink-0 items-center justify-center rounded-lg border', classiDelTonoDelDaFare(voce.tono)]"
                                >
                                    <component :is="voce.icona" class="size-4" aria-hidden="true" />
                                </span>
                                <span>{{ testo(voce.titolo, voce.valoriDelTitolo) }}</span>
                            </h3>
                            <p data-campo="serve" class="text-muted-foreground mt-2 text-[13px] leading-relaxed">
                                {{ trans(`${radice(scheda, voce)}.serve`) }}
                            </p>

                            <!-- Il bollettino in piccolo: la cifra, le rate scadute in rosso, i quattro dati da copiare. -->
                            <div
                                v-if="voce.schema === 'bollettino'"
                                data-schema="bollettino"
                                class="border-border mt-3 overflow-hidden rounded-lg border"
                            >
                                <div class="border-border bg-muted/50 flex flex-wrap items-end justify-between gap-x-3 gap-y-1 border-b px-3 py-2.5">
                                    <div>
                                        <div class="text-muted-foreground text-xs font-medium">
                                            {{ trans('portale.bonifico.etichetta_da_versare') }}
                                        </div>
                                        <div data-campo="cifra" class="text-foreground text-lg leading-tight font-bold tracking-tight tabular-nums">
                                            {{ euro(TOBIA.scaduto) }}
                                        </div>
                                    </div>
                                    <div class="text-muted-foreground text-xs">
                                        {{ transChoice('portale.bonifico.matrice_rate', 5) }},
                                        <span :class="classiDelTono('critico')">{{
                                            transChoice('portale.bonifico.matrice_scadute', 5, { giorno: PRIMA_SCADENZA })
                                        }}</span>
                                    </div>
                                </div>
                                <dl class="divide-border divide-y">
                                    <div
                                        v-for="dato in datiDelBollettino()"
                                        :key="dato.chiave"
                                        :data-dato="dato.chiave"
                                        class="grid grid-cols-[6.5rem_minmax(0,1fr)] gap-2 px-3 py-1.5 text-xs"
                                    >
                                        <dt class="text-muted-foreground">{{ dato.etichetta }}</dt>
                                        <dd class="text-foreground font-medium [overflow-wrap:anywhere]">{{ dato.valore }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <!-- I passi della segnalazione: la banca, il pulsante, la verifica dello studio, la rata pagata. -->
                            <ol v-if="voce.schema === 'passi'" data-schema="passi" class="mt-3 flex flex-wrap items-center gap-x-1.5 gap-y-2 text-xs">
                                <li class="inline-flex items-center gap-1.5">
                                    <span :class="PASSO">{{ trans('portale.guida.posizione.pagare.segnala.passo_banca') }}</span>
                                    <ArrowRight class="text-muted-foreground size-3.5" aria-hidden="true" />
                                </li>
                                <li class="inline-flex items-center gap-1.5">
                                    <span :class="PULSANTE_FINTO">{{ trans('portale.bonifico.titolo') }}</span>
                                    <ArrowRight class="text-muted-foreground size-3.5" aria-hidden="true" />
                                </li>
                                <li class="inline-flex items-center gap-1.5">
                                    <BadgeElenco tono="azzurro">{{ trans('portale.bonifico.in_verifica_badge') }}</BadgeElenco>
                                    <ArrowRight class="text-muted-foreground size-3.5" aria-hidden="true" />
                                </li>
                                <li class="inline-flex items-center">
                                    <BadgeElenco tono="verde"
                                        ><Check class="size-3" aria-hidden="true" />{{ trans('portale.stati.pagata') }}</BadgeElenco
                                    >
                                </li>
                            </ol>

                            <!-- Il conto del bollettino con € 30,00 di credito: le rate, meno il credito, uguale da versare. -->
                            <div v-if="voce.schema === 'conto'" data-schema="conto" class="mt-3 flex flex-wrap items-center gap-1.5 text-xs">
                                <span :class="[PEZZO_DEL_CONTO, classiDelTonoDelDaFare('neutro')]">
                                    {{ trans('portale.bonifico.le_rate') }} <strong class="tabular-nums">{{ euro(TOBIA.scaduto) }}</strong>
                                </span>
                                <Minus class="text-muted-foreground size-3.5" aria-hidden="true" />
                                <span :class="[PEZZO_DEL_CONTO, classiDelTonoDelDaFare('positivo')]">
                                    {{ trans('portale.bonifico.conto_dal_credito') }} <strong class="tabular-nums">{{ euro(TOBIA.poco) }}</strong>
                                </span>
                                <Equal class="text-muted-foreground size-3.5" aria-hidden="true" />
                                <span :class="[PEZZO_DEL_CONTO, 'border-border bg-card text-foreground font-semibold']">
                                    {{ trans('portale.bonifico.etichetta_da_versare') }}
                                    <strong class="tabular-nums">{{ euro(TOBIA.versare) }}</strong>
                                </span>
                            </div>

                            <dl v-if="voce.casi" class="divide-border border-border mt-3 divide-y overflow-hidden rounded-lg border">
                                <div
                                    v-for="caso in voce.casi"
                                    :key="caso.chiave"
                                    :data-caso="caso.chiave"
                                    class="grid gap-1 px-3 py-2 sm:grid-cols-[minmax(0,10.5rem)_minmax(0,1fr)] sm:gap-3"
                                >
                                    <dt class="text-foreground flex items-start gap-2 text-xs leading-snug font-semibold">
                                        <!-- Il punto della linea, con la spunta della pagata e l'arco verde della pagata in parte. -->
                                        <span
                                            v-if="caso.punto"
                                            aria-hidden="true"
                                            :class="[
                                                'relative mt-px flex size-3.5 shrink-0 items-center justify-center rounded-full border-2',
                                                classiDelCerchioLegenda(caso.punto),
                                            ]"
                                        >
                                            <Check v-if="caso.punto === 'pagata'" class="size-2" :stroke-width="3.25" />
                                            <svg
                                                v-if="caso.punto === 'parziale'"
                                                class="pointer-events-none absolute -inset-[2px] size-3.5"
                                                :class="classiArcoVersamentoParziale()"
                                                viewBox="0 0 20 20"
                                            >
                                                <circle
                                                    cx="10"
                                                    cy="10"
                                                    r="8.5"
                                                    fill="none"
                                                    stroke-width="2.8"
                                                    transform="rotate(-90 10 10)"
                                                    pathLength="100"
                                                    stroke-dasharray="35 65"
                                                />
                                            </svg>
                                        </span>
                                        <span>{{ nomeDelCaso(scheda, voce, caso) }}</span>
                                    </dt>
                                    <dd class="text-muted-foreground text-[13px] leading-snug">{{ esempioDelCaso(scheda, voce, caso) }}</dd>
                                </div>
                            </dl>

                            <p
                                v-if="voce.conta"
                                data-campo="conta"
                                :class="[
                                    'mt-3 flex items-start gap-2 rounded-lg border px-3 py-2 text-[13px] leading-snug',
                                    classiDelTonoDelDaFare('informazione'),
                                ]"
                            >
                                <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                <span>{{ testo(`${radice(scheda, voce)}.conta`, voce.valoriDellaConta) }}</span>
                            </p>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
