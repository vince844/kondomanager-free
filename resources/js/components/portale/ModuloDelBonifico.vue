<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Check, Clock, Copy, Info } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giorniFra, scaduteDellaCifra, type MessaggioDelModulo, type RigaDelContoDellaMatrice } from '@/lib/portale/bollettino';
import { copiaNegliAppunti, importoDaCopiare, testoDellaCopia, unisciAllItaliana, type CampoDaCopiare } from '@/lib/portale/bonifico';
import { classiDelTono, coloriDelBollettino, giornoInItaliano } from '@/lib/portale/posizione';
import type { ContoDelBonifico } from '@/types/portale';

// Il bollettino del bonifico (1.13.0-beta.6, decisione 1630, la forma C): a sinistra la matrice, scura nel tema chiaro e chiara nel tema scuro, con la
// cifra da versare, quante rate, l'eventuale conto e chi paga; a destra, oltre la perforazione, i dati nell'ordine in cui li chiede l'app della banca
// (beneficiario, IBAN, importo, causale), ognuno con la sua «Copia», e in fondo il pulsante. Serve al palazzo («Da pagare adesso») e, più piccolo, a
// ogni gestione che si paga a parte. Il caso: Tobia Cecchino, € 96,25 in 5 rate, «Condominio via roma», IBAN IT60 X054 2811 1010 0000 0123 456.
//
// Le regole sono di chi lo usa (quali rate contano, quando c'è il pulsante, che cosa apre): qui si scrivono soltanto. Il pulsante emette `premi`.
defineOptions({
    name: 'ModuloDelBonifico',
});

const props = withDefaults(
    defineProps<{
        /** La gestione a parte: la matrice è più stretta e la cifra più piccola. */
        piccolo?: boolean;
        cifra: number;
        /** Le rate che la cifra conta (quelle di serie), per «5 rate, scadute dal 05/01/2026». */
        rateDellaCifra: ReadonlyArray<{ scaduta: boolean; scadenza: string | null }>;
        /** Il prossimo giorno di scadenza della cifra, `AAAA-MM-GG`. */
        entro?: string | null;
        /** Il giorno del server, per «fra 15 giorni». */
        oggi?: string | null;
        /** Le sigle delle rate che il credito paga tutte, con la cifra a € 0,00 (decisione 1614). */
        sigleDelCredito?: string[];
        /** Tutte le rate della cifra sono già segnalate allo studio: il badge «In verifica» e niente pulsante. */
        segnalate?: boolean;
        /** Il conto in chiaro sotto la cifra: «Le rate € 96,25 · Dal tuo credito − € 30,00». */
        conto?: RigaDelContoDellaMatrice[];
        /** Chi paga e i suoi interni, se il server li manda. */
        nome?: string | null;
        interni?: string[];
        titolo: string;
        /** Il conto su cui versare; `null` se lo studio non l'ha ancora indicato. */
        datiDelConto: ContoDelBonifico | null;
        causale: string | null;
        /** I dati da copiare: senza (il credito paga, tutto è segnalato) il corpo dice solo la frase. */
        campi: boolean;
        messaggi?: MessaggioDelModulo[];
        /** «I condòmini possono segnalare i bonifici» (decisione 1615): spento, il fondo dice che lo studio li registra dall'estratto conto. */
        segnalazioni?: boolean;
        pulsante?: { azione: 'ho-fatto-il-bonifico' | 'chiedi-il-credito'; testo: string } | null;
    }>(),
    {
        piccolo: false,
        entro: null,
        oggi: null,
        sigleDelCredito: () => [],
        segnalate: false,
        conto: () => [],
        nome: null,
        interni: () => [],
        messaggi: () => [],
        segnalazioni: true,
        pulsante: null,
    },
);

const emit = defineEmits<{
    premi: [];
}>();

const { euro } = useCurrencyFormatter();

const scadute = computed(() => scaduteDellaCifra(props.rateDellaCifra));

// «Da versare entro il 05/01/2027» solo quando niente è scaduto: con una rata in ritardo la cifra va versata adesso.
const etichetta = computed(() =>
    props.entro && props.cifra > 0 && scadute.value === null
        ? trans('portale.bonifico.etichetta_entro', { giorno: giornoInItaliano(props.entro) })
        : trans('portale.bonifico.etichetta_da_versare'),
);

/** Il sottotitolo della cifra: le rate e, in rosso, da quando sono scadute; senza scadute, fra quanti giorni. */
const sotto = computed<{ testo: string; rosso: string | null } | null>(() => {
    if (props.sigleDelCredito.length > 0) {
        return { testo: transChoice('portale.bonifico.matrice_credito_paga', props.sigleDelCredito.length), rosso: null };
    }
    if (props.segnalate) {
        return { testo: trans('portale.bonifico.matrice_segnalate'), rosso: null };
    }
    const quante = props.rateDellaCifra.length;
    if (quante === 0 || props.cifra <= 0) {
        return null;
    }
    const rate = transChoice('portale.bonifico.matrice_rate', quante);
    const s = scadute.value;
    if (s) {
        const giorno = giornoInItaliano(s.dal);

        return {
            testo: rate,
            rosso: s.tutte
                ? transChoice('portale.bonifico.matrice_scadute', s.quante, { giorno })
                : transChoice('portale.bonifico.matrice_alcune_scadute', s.quante, { giorno }),
        };
    }
    const fra = giorniFra(props.oggi, props.entro);

    return { testo: fra === null || fra < 0 ? rate : `${rate}, ${transChoice('portale.bonifico.matrice_fra', fra)}`, rosso: null };
});

const interni = computed(() =>
    props.interni.length === 0 ? null : transChoice('portale.bonifico.interni', props.interni.length, { interni: unisciAllItaliana(props.interni) }),
);

const conIDati = computed(() => props.campi && props.datiDelConto !== null);

// Il fondo: la banca e la causale da copiare com'è; con le segnalazioni spente, che lo studio registra dall'estratto conto (scena 9); dopo la richiesta
// del credito o con tutto segnalato, che cosa succede dopo (scene 5 e 6).
const fondo = computed<string | null>(() => {
    if (props.segnalazioni === false) {
        return props.campi ? trans('portale.bonifico.segnalazioni_spente') : null;
    }
    if (props.sigleDelCredito.length > 0) {
        return props.pulsante ? trans('portale.bonifico.dopo_la_richiesta', { stato: trans('portale.segnalazione.credito_in_verifica') }) : null;
    }
    if (props.segnalate) {
        return trans('portale.bonifico.dopo_la_registrazione');
    }
    if (!conIDati.value) {
        return null;
    }
    const pezzi = [
        props.datiDelConto?.banca ? trans('portale.bonifico.conto_presso', { banca: props.datiDelConto.banca }) : null,
        props.causale ? trans('portale.come_pagare.causale_aiuto') : null,
    ].filter((p): p is string => p !== null);

    return pezzi.length === 0 ? null : pezzi.join(' · ');
});

const campiDaCopiare = computed<{ campo: CampoDaCopiare; etichetta: string; valore: string; copia: string }[]>(() => {
    const conto = props.datiDelConto;
    if (!conto) {
        return [];
    }
    const righe: { campo: CampoDaCopiare; etichetta: string; valore: string; copia: string }[] = [
        { campo: 'beneficiario', etichetta: trans('portale.bonifico.beneficiario'), valore: conto.intestatario, copia: conto.intestatario },
        { campo: 'iban', etichetta: trans('portale.come_pagare.iban'), valore: conto.iban, copia: conto.iban },
    ];
    if (props.cifra > 0) {
        righe.push({
            campo: 'importo',
            etichetta: trans('portale.bonifico.importo'),
            valore: euro(props.cifra),
            copia: importoDaCopiare(props.cifra),
        });
    }
    if (props.causale) {
        righe.push({ campo: 'causale', etichetta: trans('portale.come_pagare.causale'), valore: props.causale, copia: props.causale });
    }

    return righe;
});

// La «Copia» con la sola icona, piccola (decisione 1622); dopo la copia, per un momento, la spunta verde al suo posto, e la frase sotto i dati.
const PULSANTE_COPIA =
    'inline-flex size-[26px] shrink-0 cursor-pointer items-center justify-center rounded-md border border-neutral-300 bg-card text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
const esito = ref<{ campo: CampoDaCopiare; riuscita: boolean } | null>(null);
const appenaCopiato = ref<CampoDaCopiare | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;

async function copia(campo: CampoDaCopiare, testo: string): Promise<void> {
    if (testo === '') {
        return;
    }
    const riuscita = await copiaNegliAppunti(testo);
    esito.value = { campo, riuscita };
    appenaCopiato.value = riuscita ? campo : null;
    if (timer) {
        clearTimeout(timer);
    }
    timer = riuscita ? setTimeout(() => (appenaCopiato.value = null), 1500) : null;
}

onBeforeUnmount(() => {
    if (timer) {
        clearTimeout(timer);
    }
});

const ICONE = { spunta: Check, orologio: Clock, info: Info } as const;
</script>

<template>
    <div data-modulo data-campo="cifra" :data-piccolo="piccolo ? 'si' : 'no'" class="@container min-w-0">
        <div
            :class="[
                'border-border bg-card relative grid grid-cols-1 rounded-[14px] border',
                piccolo ? '@min-[640px]:grid-cols-[200px_minmax(0,1fr)]' : '@min-[640px]:grid-cols-[240px_minmax(0,1fr)]',
            ]"
        >
            <!-- Le due tacche della perforazione, del colore della pagina: solo quando la matrice sta a sinistra. -->
            <span
                aria-hidden="true"
                :class="[
                    'border-border dark:bg-background absolute -top-[9px] z-[1] hidden size-[17px] rounded-full border bg-slate-50 [clip-path:inset(50%_0_0_0)] @min-[640px]:block',
                    piccolo ? 'left-[192px]' : 'left-[232px]',
                ]"
            />
            <span
                aria-hidden="true"
                :class="[
                    'border-border dark:bg-background absolute -bottom-[9px] z-[1] hidden size-[17px] rounded-full border bg-slate-50 [clip-path:inset(0_0_50%_0)] @min-[640px]:block',
                    piccolo ? 'left-[192px]' : 'left-[232px]',
                ]"
            />

            <!-- La matrice. -->
            <div
                data-parte="matrice"
                class="relative flex min-w-0 flex-col gap-1.5 rounded-t-[13px] bg-neutral-900 px-[22px] py-5 text-white @min-[640px]:rounded-tr-none @min-[640px]:rounded-bl-[13px] dark:bg-neutral-100 dark:text-neutral-950"
            >
                <span data-campo="etichetta" class="text-xs font-medium tracking-[.06em] text-neutral-400 uppercase dark:text-neutral-500">{{
                    etichetta
                }}</span>
                <strong
                    data-campo="cifra-importo"
                    :class="['leading-[1.05] font-bold tracking-tight tabular-nums', piccolo ? 'text-[28px]' : 'text-[34px]']"
                >
                    <ImportoEuro :centesimi="cifra" />
                </strong>
                <span v-if="sotto" data-campo="cifra-sotto" class="text-[13px] text-neutral-300 dark:text-neutral-600">
                    {{ sotto.testo
                    }}<template v-if="sotto.rosso"
                        >, <span data-campo="scadute-dal" :class="coloriDelBollettino('scadute')">{{ sotto.rosso }}</span></template
                    >
                </span>
                <dl
                    v-if="conto.length > 0"
                    data-campo="conto"
                    class="mt-1 grid grid-cols-[minmax(0,1fr)_auto] gap-x-2.5 gap-y-0.5 border-t border-white/15 pt-2 text-[12.5px] text-neutral-300 dark:border-neutral-950/15 dark:text-neutral-600"
                >
                    <template v-for="riga in conto" :key="riga.chiave">
                        <dt :data-conto="riga.chiave">{{ riga.etichetta }}</dt>
                        <dd :data-conto-importo="riga.chiave" class="text-right whitespace-nowrap tabular-nums">
                            {{ riga.meno ? `− ${euro(riga.importo)}` : euro(riga.importo) }}
                        </dd>
                    </template>
                </dl>
                <p v-if="nome" data-campo="chi" class="mt-auto pt-3.5 text-[12.5px] text-neutral-300 dark:text-neutral-600">
                    <span data-campo="nome" class="block">{{ nome }}</span>
                    <span v-if="interni" data-campo="interni" class="block">{{ interni }}</span>
                </p>
                <!-- La perforazione: verticale accanto ai dati, orizzontale sul telefono. -->
                <span
                    aria-hidden="true"
                    class="border-card absolute right-3.5 -bottom-px left-3.5 border-b-2 border-dashed @min-[640px]:top-3.5 @min-[640px]:-right-px @min-[640px]:bottom-3.5 @min-[640px]:left-auto @min-[640px]:border-r-2 @min-[640px]:border-b-0"
                />
            </div>

            <!-- Il corpo: i dati del bonifico. -->
            <div data-parte="corpo" class="relative flex min-w-0 flex-col px-[22px] pt-3.5 pb-4">
                <div :class="['flex items-center justify-between gap-2', segnalate ? 'mb-2.5' : 'mb-1.5']">
                    <h4
                        data-campo="titolo-del-modulo"
                        class="text-muted-foreground flex min-w-0 flex-1 items-center justify-between gap-2 text-xs font-semibold tracking-[.06em] uppercase"
                    >
                        <span>{{ titolo }}</span>
                        <slot name="badge" />
                    </h4>
                    <BadgeElenco v-if="segnalate" tono="azzurro" data-campo="stato">{{ trans('portale.bonifico.in_verifica_badge') }}</BadgeElenco>
                </div>

                <div class="flex flex-1 flex-col pb-3">
                    <dl v-if="conIDati" data-gruppo="dati" class="flex flex-col">
                        <div
                            v-for="(riga, indice) in campiDaCopiare"
                            :key="riga.campo"
                            :data-campo="riga.campo"
                            :class="[
                                'grid grid-cols-[minmax(0,1fr)_26px] items-center gap-x-3 gap-y-0.5 py-2 @min-[640px]:grid-cols-[110px_minmax(0,1fr)_26px] @min-[640px]:py-2.5',
                                indice > 0 ? 'border-border/60 border-t' : '',
                            ]"
                        >
                            <dt class="text-muted-foreground col-span-2 text-[13px] @min-[640px]:col-span-1">{{ riga.etichetta }}</dt>
                            <dd
                                :data-valore="riga.campo"
                                :class="[
                                    'text-foreground min-w-0 text-sm font-semibold wrap-anywhere',
                                    riga.campo === 'iban' ? 'tracking-[.04em]' : '',
                                    riga.campo === 'importo' ? 'tabular-nums' : '',
                                ]"
                            >
                                {{ riga.valore }}
                            </dd>
                            <button
                                type="button"
                                :data-azione="`copia-${riga.campo}`"
                                :class="[
                                    PULSANTE_COPIA,
                                    appenaCopiato === riga.campo ? coloriDelBollettino('copiato') : '',
                                ]"
                                :aria-label="trans('portale.bonifico.copia_il_campo', { campo: riga.etichetta })"
                                :title="trans('portale.bonifico.copia_il_campo', { campo: riga.etichetta })"
                                @click="copia(riga.campo, riga.copia)"
                            >
                                <component :is="appenaCopiato === riga.campo ? Check : Copy" aria-hidden="true" class="size-3.5 shrink-0" />
                            </button>
                        </div>
                    </dl>
                    <p v-else-if="campi" data-campo="conto-mancante" class="text-muted-foreground py-2 text-[13px]">
                        {{ trans('portale.come_pagare.conto_mancante') }}
                    </p>

                    <p v-if="esito?.riuscita" data-esito="copiata" role="status" :class="['pt-1 text-xs font-medium', classiDelTono('positivo')]">
                        {{ trans(testoDellaCopia(esito.campo, true)) }}
                    </p>
                    <p v-else-if="esito" data-esito="non-copiata" role="status" :class="['pt-1 text-xs font-medium', classiDelTono('critico')]">
                        {{ trans(testoDellaCopia(esito.campo, false)) }}
                    </p>

                    <div v-if="messaggi.length > 0" class="mt-1.5 flex flex-col gap-2">
                        <div
                            v-for="(messaggio, indice) in messaggi"
                            :key="`${messaggio.campo}-${indice}`"
                            :data-messaggio="messaggio.tono"
                            :class="[
                                'flex items-start gap-3 rounded-[10px] border px-4 py-3 text-sm leading-snug',
                                messaggio.tono === 'positivo'
                                    ? coloriDelBollettino('messaggio')
                                    : 'border-border bg-muted/40 text-foreground',
                            ]"
                        >
                            <span
                                aria-hidden="true"
                                :class="[
                                    'bg-card flex size-[26px] shrink-0 items-center justify-center rounded-full border',
                                    messaggio.tono === 'positivo'
                                        ? coloriDelBollettino('cerchio')
                                        : 'border-border text-muted-foreground',
                                ]"
                            >
                                <component :is="ICONE[messaggio.icona]" class="size-3.5" />
                            </span>
                            <p :data-campo="messaggio.campo" class="min-w-0 pt-0.5">{{ messaggio.testo }}</p>
                        </div>
                    </div>
                </div>

                <div
                    v-if="fondo || pulsante"
                    data-parte="fondo"
                    class="border-border flex flex-col items-stretch gap-3 border-t pt-3 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between"
                >
                    <span data-campo="fondo" class="text-muted-foreground min-w-0 text-[13px]">{{ fondo }}</span>
                    <button
                        v-if="pulsante"
                        type="button"
                        :data-azione="pulsante.azione"
                        class="border-neutral-950 bg-neutral-950 text-white hover:bg-neutral-800 dark:border-white dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200 inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border px-3.5 text-[13px] font-semibold whitespace-nowrap shadow-2xs transition-colors"
                        @click="emit('premi')"
                    >
                        {{ pulsante.testo }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
