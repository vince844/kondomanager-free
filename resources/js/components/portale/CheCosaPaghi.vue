<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import {
    RIGHE_NELLA_TABELLA,
    conPiuUnita,
    gruppiPerUnita,
    pagataDalCredito,
    pagataInParteDalCredito,
    type ContoDellaTabella,
} from '@/lib/portale/bollettino';
import { chiaveDellaSegnalazione, classiDelTono, creditoDiPrima, giornoInItaliano } from '@/lib/portale/posizione';
import { fraseDelResto } from '@/lib/portale/vociDelBollettino';
import type { RataDaPagareAdesso } from '@/types/portale';

// «Che cosa paghi», sotto il bollettino (1.13.0-beta.6, decisione 1630): una riga per rata, con il nome in grassetto, la gestione in grigio (non sul
// telefono), «da N giorni» in rosso solo se è scaduta, e quanto resta. Con più unità le righe si dividono per interno, con il totale dell'interno nella
// riga del gruppo; poi «In tutto» e, se il credito o un bonifico segnalato tolgono qualcosa, il conto fino a «Da versare». Le prime sei righe stanno qui:
// «Vedi tutte le 15 rate» apre il cassetto con l'elenco intero (decisione 1630 (2)). Le cifre sono del server; qui si somma solo il totale dell'interno.
defineOptions({
    name: 'CheCosaPaghi',
});

const props = withDefaults(
    defineProps<{
        rate: RataDaPagareAdesso[];
        conto: ContoDellaTabella;
        /** La cifra unica c'è (dati di oggi): le righe dicono il credito di adesso e le rate coperte. */
        conLaCifra?: boolean;
        /** Il pulsante del bollettino, ripetuto nel piede del cassetto; `null` se il bollettino non l'ha. */
        pulsante?: { azione: 'ho-fatto-il-bonifico' | 'chiedi-il-credito'; testo: string } | null;
    }>(),
    { conLaCifra: true, pulsante: null },
);

const emit = defineEmits<{
    /** Il pulsante del cassetto: lo stesso del bollettino. */
    bonifico: [];
}>();

const { euro } = useCurrencyFormatter();

const mostrate = computed(() => props.rate.slice(0, RIGHE_NELLA_TABELLA));
const nascoste = computed(() => props.rate.slice(RIGHE_NELLA_TABELLA));
const piuUnita = computed(() => conPiuUnita(props.rate));
const gruppi = computed(() => gruppiPerUnita(mostrate.value, props.rate));
const gruppiDelCassetto = computed(() => gruppiPerUnita(props.rate));

const etichettaDelGruppo = (unita: string | null) => unita ?? trans('portale.posizione.da_pagare_adesso.senza_unita');
const chiaveDelGruppo = (unita: string | null) => unita ?? '-';

const cassetto = ref(false);

// Il pulsante del cassetto chiude il cassetto e poi apre la finestra del bonifico, come il pulsante del bollettino: mai due finestre una sopra l'altra.
async function premiNelCassetto(): Promise<void> {
    cassetto.value = false;
    await nextTick();
    emit('bonifico');
}

const inVerifica = (rata: RataDaPagareAdesso) => rata.segnalazione === 'in_verifica';

/** «da 350 giorni» nella tabella; senza i giorni, il giorno; «entro il 05/01/2027» per una rata non ancora scaduta. */
function quando(rata: RataDaPagareAdesso): string {
    const giorno = giornoInItaliano(rata.scadenza);
    if (rata.scaduta) {
        return rata.giorni_ritardo !== null && rata.giorni_ritardo > 0
            ? transChoice('portale.posizione.da_pagare_adesso.da_giorni', rata.giorni_ritardo)
            : trans('portale.posizione.da_pagare_adesso.scaduta_il_solo', { giorno });
    }

    return giorno ? trans('portale.bonifico.entro_il_minuscolo', { giorno }) : trans('portale.posizione.da_pagare_adesso.da_pagare');
}

/** Nel cassetto c'è posto per la frase intera: «scaduta il 05/01/2026, da 350 giorni». */
function quandoPerIntero(rata: RataDaPagareAdesso): string {
    const giorno = giornoInItaliano(rata.scadenza);
    if (rata.scaduta) {
        return rata.giorni_ritardo !== null && rata.giorni_ritardo > 0
            ? transChoice('portale.posizione.da_pagare_adesso.scaduta_il', rata.giorni_ritardo, { giorno })
            : trans('portale.posizione.da_pagare_adesso.scaduta_il_solo', { giorno });
    }

    return giorno ? trans('portale.posizione.da_pagare_adesso.entro_il', { giorno }) : trans('portale.posizione.da_pagare_adesso.da_pagare');
}

// Il rosso resta solo su «da N giorni» (decisione 1630 (1)), e non sulle rate già segnalate: per loro non c'è niente da fare.
const classeDelQuando = (rata: RataDaPagareAdesso) => (rata.scaduta && !inVerifica(rata) ? classiDelTono('critico') : 'text-muted-foreground');

/** «Int. 8 € 100,00 · Box 12 € 20,00»: solo per una rata di più unità, perché il gruppo dice già l'unità. */
function spaccato(rata: RataDaPagareAdesso): string | null {
    const unita = rata.spaccato ?? [];

    return unita.length > 1 ? unita.map((u) => `${u.nome} ${euro(u.residuo)}`).join(' · ') : null;
}

const coperta = (rata: RataDaPagareAdesso) => props.conLaCifra && pagataDalCredito(rata);
/** Perché della rata si versa meno del suo resto: il credito che la paga in parte, o la parte già in un bonifico segnalato (Coda 1219). */
const inParte = (rata: RataDaPagareAdesso) =>
    props.conLaCifra && (pagataInParteDalCredito(rata) || (rata.gia_segnalato ?? 0) > 0) ? fraseDelResto(rata, euro) : null;
/** Il credito in verde, come nel resto del portale; la parte già segnalata in grigio, come il bonifico in verifica: non c'è niente da fare. */
const classeDelResto = (rata: RataDaPagareAdesso) => ((rata.gia_segnalato ?? 0) > 0 ? 'text-muted-foreground' : classiDelTono('positivo'));

const righeDelConto = computed(() => {
    const c = props.conto;
    if (c.da_versare === null) {
        return [];
    }
    const righe: { chiave: string; etichetta: string; importo: string }[] = [];
    if (c.dal_credito > 0) {
        righe.push({ chiave: 'dal-credito', etichetta: trans('portale.bonifico.conto_dal_credito'), importo: `− ${euro(c.dal_credito)}` });
    }
    if (c.in_verifica > 0) {
        righe.push({ chiave: 'in-verifica', etichetta: trans('portale.bonifico.in_verifica_badge'), importo: `− ${euro(c.in_verifica)}` });
    }
    if (c.fuori > 0) {
        righe.push({ chiave: 'fuori', etichetta: trans('portale.bonifico.non_si_segnala'), importo: `− ${euro(c.fuori)}` });
    }
    righe.push({ chiave: 'da-versare', etichetta: trans('portale.bonifico.etichetta_da_versare'), importo: euro(c.da_versare) });

    return righe;
});

const sommaNascoste = computed(() => nascoste.value.reduce((somma, r) => somma + r.residuo, 0));

// Le celle: strette sul telefono, dove le colonne sono tre; più larghe dove c'è anche la gestione.
const CELLA = 'px-2 py-2.5 align-baseline first:pl-4 last:pr-4 @min-[640px]:px-3 @min-[640px]:first:pl-[18px] @min-[640px]:last:pr-[18px]';
const CELLA_DEL_GRUPPO = 'px-2 py-[7px] first:pl-4 last:pr-4 @min-[640px]:px-3 @min-[640px]:first:pl-[18px] @min-[640px]:last:pr-[18px]';
// Il badge accanto al nome: sul telefono la colonna è stretta, e «Richiesta del credito in verifica» va a capo dentro il badge invece di allargare la
// tabella oltre lo schermo.
const BADGE_NELLA_RIGA = 'h-auto min-h-[22px] py-0.5 align-[1px] whitespace-normal';
const PULSANTE_CHIARO =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
</script>

<template>
    <div data-riquadro="che-cosa-paghi" class="border-border bg-card @container min-w-0 rounded-xl border">
        <div class="border-border flex items-center justify-between gap-3 border-b px-4 py-3 @min-[640px]:px-[18px]">
            <h4 class="text-foreground text-sm font-semibold">{{ trans('portale.posizione.da_pagare_adesso.che_cosa_paghi') }}</h4>
            <span class="text-muted-foreground text-[13px]">{{ trans('portale.posizione.da_pagare_adesso.una_riga_per_rata') }}</span>
        </div>

        <table class="w-full border-collapse text-[13px]">
            <tbody>
                <template v-for="gruppo in gruppi" :key="chiaveDelGruppo(gruppo.unita)">
                    <tr
                        v-if="piuUnita"
                        :data-gruppo="etichettaDelGruppo(gruppo.unita)"
                        class="border-border/60 bg-muted/40 border-t first:border-t-0"
                    >
                        <td colspan="3" :class="[CELLA_DEL_GRUPPO, 'text-muted-foreground text-xs font-semibold tracking-[.05em] uppercase']">
                            {{ etichettaDelGruppo(gruppo.unita) }}
                        </td>
                        <td
                            data-campo="totale-del-gruppo"
                            :aria-label="
                                trans('portale.posizione.da_pagare_adesso.totale_del_gruppo', {
                                    unita: etichettaDelGruppo(gruppo.unita),
                                    importo: euro(gruppo.totale),
                                })
                            "
                            :class="[CELLA_DEL_GRUPPO, 'text-foreground text-right font-semibold whitespace-nowrap tabular-nums']"
                        >
                            <ImportoEuro :centesimi="gruppo.totale" />
                        </td>
                    </tr>
                    <tr
                        v-for="rata in gruppo.rate"
                        :key="rata.id"
                        :data-da-pagare="rata.id"
                        :data-scaduta="rata.scaduta ? 'si' : 'no'"
                        class="border-border/60 border-t first:border-t-0"
                    >
                        <td :class="[CELLA, 'min-w-0']">
                            <span data-campo="titolo" class="text-foreground mr-1.5 font-semibold">{{ rata.titolo }}</span>
                            <!-- Il bonifico già segnalato: per lo studio la rata non è ancora pagata, e resta qui finché non lo registra. -->
                            <BadgeElenco v-if="inVerifica(rata)" tono="azzurro" data-segnalazione="in_verifica" :class="BADGE_NELLA_RIGA">
                                {{ trans(chiaveDellaSegnalazione('in_verifica', rata.richiesta_del_credito === true)) }}
                            </BadgeElenco>
                            <BadgeElenco
                                v-else-if="rata.segnalazione === 'rifiutata'"
                                tono="ambra"
                                data-segnalazione="rifiutata"
                                :class="BADGE_NELLA_RIGA"
                            >
                                {{ trans('portale.bonifico.da_rivedere') }}
                            </BadgeElenco>
                            <BadgeElenco v-else-if="coperta(rata)" tono="verde" data-segnalazione="coperta" :class="BADGE_NELLA_RIGA">
                                {{ trans('portale.bonifico.coperta') }}
                            </BadgeElenco>
                            <span v-if="spaccato(rata)" data-campo="spaccato" class="text-muted-foreground mt-0.5 block text-xs">{{
                                spaccato(rata)
                            }}</span>
                            <!-- La parte già pagata dal credito degli anni prima (decisione 1537 (2)). -->
                            <span
                                v-if="creditoDiPrima(rata.residuo, rata.dal_credito)"
                                data-campo="dal-credito"
                                class="text-muted-foreground mt-0.5 block text-xs"
                            >
                                {{ trans('portale.rate.dal_credito', { importo: euro(rata.dal_credito ?? 0) }) }}
                            </span>
                            <!-- Il credito tolto adesso (Coda 1063) e la parte già segnalata (Coda 1219): «€ 30,00 dal tuo credito: da versare € 20,00». -->
                            <span
                                v-if="inParte(rata)"
                                :data-campo="(rata.gia_segnalato ?? 0) > 0 ? 'gia-segnalato' : 'dal-credito-ora'"
                                :class="['mt-0.5 block text-xs', classeDelResto(rata)]"
                            >
                                {{ inParte(rata) }}
                            </span>
                            <span
                                v-if="rata.segnalazione === 'rifiutata' && rata.motivo"
                                data-campo="motivo"
                                class="text-muted-foreground mt-0.5 block text-xs"
                            >
                                {{ rata.motivo }}
                            </span>
                        </td>
                        <!-- Sotto i 640 px la colonna resta, larga zero: così il gruppo e «In tutto» (tre colonne più l'importo) restano allineati alle righe. -->
                        <td data-campo="gestione" :class="[CELLA, 'text-muted-foreground @max-[640px]:w-0 @max-[640px]:p-0']"><span class="hidden @min-[640px]:inline">{{ rata.gestione }}</span></td>
                        <td data-campo="quando" :title="quandoPerIntero(rata)" :class="[CELLA, 'text-xs whitespace-nowrap', classeDelQuando(rata)]">
                            {{ quando(rata) }}
                        </td>
                        <td data-campo="residuo" :class="[CELLA, 'text-foreground text-right font-semibold whitespace-nowrap tabular-nums']">
                            <ImportoEuro :centesimi="rata.residuo" />
                        </td>
                    </tr>
                </template>

                <tr v-if="nascoste.length > 0" class="border-border/60 border-t">
                    <td colspan="4" class="px-4 py-3 @min-[640px]:px-[18px]">
                        <button
                            type="button"
                            data-azione="vedi-tutte-le-rate"
                            class="text-foreground decoration-muted-foreground hover:decoration-foreground cursor-pointer font-semibold underline underline-offset-[3px]"
                            @click="cassetto = true"
                        >
                            {{ transChoice('portale.posizione.da_pagare_adesso.vedi_tutte', rate.length) }}
                        </button>
                        <span data-campo="ne-mancano" class="text-muted-foreground">
                            · {{ transChoice('portale.posizione.da_pagare_adesso.ne_mancano', nascoste.length, { importo: euro(sommaNascoste) }) }}
                        </span>
                    </td>
                </tr>

                <tr data-campo="in-tutto" class="border-border text-foreground border-t font-bold">
                    <td colspan="3" :class="CELLA">{{ trans('portale.posizione.da_pagare_adesso.in_tutto') }}</td>
                    <td :class="[CELLA, 'text-right whitespace-nowrap tabular-nums']"><ImportoEuro :centesimi="conto.in_tutto" /></td>
                </tr>
                <tr
                    v-for="riga in righeDelConto"
                    :key="riga.chiave"
                    :data-conto="riga.chiave"
                    :class="riga.chiave === 'da-versare' ? 'text-foreground font-bold' : 'text-muted-foreground font-medium'"
                >
                    <td colspan="3" :class="[CELLA, 'pt-0']">{{ riga.etichetta }}</td>
                    <td :class="[CELLA, 'pt-0 text-right whitespace-nowrap tabular-nums']">{{ riga.importo }}</td>
                </tr>
            </tbody>
        </table>

        <div v-if="$slots.piede" data-campo="piede" class="border-border flex flex-col gap-2 border-t px-4 py-3 text-[13px] @min-[640px]:px-[18px]">
            <slot name="piede" />
        </div>

        <Sheet :open="cassetto" @update:open="cassetto = $event">
            <SheetContent data-cassetto="rate-da-pagare" class="flex w-full flex-col gap-0 p-0 sm:max-w-[440px] [&>button]:hidden">
                <SheetHeader class="border-border border-b px-[22px] pt-[18px] pb-3.5 text-left">
                    <div class="flex items-start justify-between gap-3">
                        <SheetTitle class="text-foreground text-[17px] font-bold tracking-tight">
                            {{ transChoice('portale.posizione.da_pagare_adesso.cassetto_titolo', rate.length) }}
                        </SheetTitle>
                        <button type="button" data-azione="chiudi-il-cassetto" :class="PULSANTE_CHIARO" @click="cassetto = false">
                            {{ trans('portale.guida.chiudi') }}
                        </button>
                    </div>
                    <SheetDescription class="text-muted-foreground mt-1 text-[13px]">
                        {{ trans('portale.posizione.da_pagare_adesso.cassetto_descrizione') }}
                    </SheetDescription>
                </SheetHeader>

                <div class="flex flex-1 flex-col gap-3.5 overflow-y-auto px-[22px] py-3.5 text-[13px]">
                    <section
                        v-for="gruppo in gruppiDelCassetto"
                        :key="chiaveDelGruppo(gruppo.unita)"
                        :data-gruppo-del-cassetto="etichettaDelGruppo(gruppo.unita)"
                    >
                        <h4
                            v-if="piuUnita"
                            class="text-muted-foreground mb-1.5 flex justify-between gap-3 text-xs font-semibold tracking-[.05em] uppercase"
                        >
                            <span>{{ etichettaDelGruppo(gruppo.unita) }}</span>
                            <span class="tracking-normal whitespace-nowrap normal-case"><ImportoEuro :centesimi="gruppo.totale" /></span>
                        </h4>
                        <div
                            v-for="(rata, indice) in gruppo.rate"
                            :key="rata.id"
                            :data-rata-del-cassetto="rata.id"
                            :class="['flex justify-between gap-3 py-2.5', indice > 0 ? 'border-border/60 border-t' : '']"
                        >
                            <div class="min-w-0">
                                <p class="text-foreground font-semibold">
                                    <span class="mr-1.5">{{ rata.titolo }}</span>
                                    <BadgeElenco v-if="inVerifica(rata)" tono="azzurro" :class="BADGE_NELLA_RIGA">
                                        {{ trans(chiaveDellaSegnalazione('in_verifica', rata.richiesta_del_credito === true)) }}
                                    </BadgeElenco>
                                    <BadgeElenco v-else-if="rata.segnalazione === 'rifiutata'" tono="ambra" :class="BADGE_NELLA_RIGA">
                                        {{ trans('portale.bonifico.da_rivedere') }}
                                    </BadgeElenco>
                                    <BadgeElenco v-else-if="coperta(rata)" tono="verde" :class="BADGE_NELLA_RIGA">{{
                                        trans('portale.bonifico.coperta')
                                    }}</BadgeElenco>
                                </p>
                                <p class="text-muted-foreground mt-0.5 text-xs">{{ rata.gestione }}</p>
                                <p :class="['mt-0.5 text-xs', classeDelQuando(rata)]">{{ quandoPerIntero(rata) }}</p>
                                <p v-if="spaccato(rata)" class="text-muted-foreground mt-0.5 text-xs">{{ spaccato(rata) }}</p>
                                <p v-if="inParte(rata)" :class="['mt-0.5 text-xs', classeDelResto(rata)]">
                                    {{ inParte(rata) }}
                                </p>
                            </div>
                            <span class="text-foreground shrink-0 font-semibold whitespace-nowrap tabular-nums"
                                ><ImportoEuro :centesimi="rata.residuo"
                            /></span>
                        </div>
                    </section>
                </div>

                <div class="border-border flex items-center justify-between gap-2.5 border-t px-[22px] py-3.5 text-[13px]">
                    <span data-campo="in-tutto-del-cassetto" class="text-foreground">
                        {{ trans('portale.posizione.da_pagare_adesso.in_tutto') }}
                        <b class="tabular-nums"><ImportoEuro :centesimi="conto.in_tutto" /></b>
                    </span>
                    <button
                        v-if="pulsante"
                        type="button"
                        :data-azione="pulsante.azione"
                        class="border-neutral-950 bg-neutral-950 text-white hover:bg-neutral-800 dark:border-white dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200 inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border px-3.5 text-[13px] font-semibold whitespace-nowrap shadow-2xs transition-colors"
                        @click="premiNelCassetto"
                    >
                        {{ pulsante.testo }}
                    </button>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
