<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Check, Copy, Info, PiggyBank } from 'lucide-vue-next';
import CheCosaPaghi from '@/components/portale/CheCosaPaghi.vue';
import ModuloDelBonifico from '@/components/portale/ModuloDelBonifico.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giornoCorto } from '@/lib/portale/casa';
import { etichettaDellaVoce } from '@/lib/portale/vociDelBollettino';
import {
    contoDellaTabella,
    creditoSulleRateFuori,
    interniDelleRate,
    rateFuoriDallaCifra,
    soloRateFuori,
    sommaDaVersare,
    sommaGiaSegnalata,
    vociDellaMatrice,
    type MessaggioDelModulo,
    type RigaDelContoDellaMatrice,
} from '@/lib/portale/bollettino';
import { copiaNegliAppunti, testoDellaCopia, unisciAllItaliana } from '@/lib/portale/bonifico';
import { classiDelTono, coloriDelBollettino } from '@/lib/portale/posizione';
import type { Bonifico, ComePagare, CreditoAParte, DaPagareAdesso, RataDelBonifico } from '@/types/portale';

// «Da pagare adesso» nella pagina della posizione, nella forma C, «Il bollettino» (1.13.0-beta.6, decisione 1630): in alto il bollettino del bonifico
// del palazzo (la matrice con la cifra unica e i dati da copiare), sotto «Che cosa paghi» con una riga per rata, divise per interno. Le rate sono quelle di
// prima: le scadute e tutte quelle del prossimo giorno di scadenza (decisione 1611 (1)), anche coperte dal credito (1525 (2)) o col bonifico in verifica.
// Le somme sono del server; il pulsante è uno solo, come prima (`bonifico`): la pagina apre la finestra della segnalazione.
//
// Il caso di partenza: Tobia Cecchino, € 96,25 in 5 rate scadute dei suoi interni 1B e 1C. Il credito che ne paga una parte (€ 30,00) si toglie nella
// matrice; quello che le paga tutte toglie i dati della banca e chiede allo studio di usarlo (decisione 1614); una rata segnalata esce dalla cifra con
// il badge della verifica. Con le segnalazioni spente (1615) niente pulsante; con il credito spento (1614) il credito si dice sotto la tabella.
// Senza rate, un riquadro basso con la spunta verde e l'IBAN in una riga.
const props = withDefaults(
    defineProps<{
        elenco: DaPagareAdesso;
        /** Il credito della persona nel palazzo, per la frase del credito quando il server non manda quello delle gestioni dell'elenco. */
        credito: number;
        /** Le rate che scadono dopo (le «da aggiungere» del bonifico del palazzo), per «Poi, entro il 15/02: …». */
        poi?: RataDelBonifico[];
        /** «I condòmini possono segnalare i bonifici» (decisione 1615): spento, nessun pulsante. Di serie acceso. */
        segnalazioni?: boolean;
        /** Con il credito spento (decisione 1614), il credito della persona gestione per gestione, da dire sotto la tabella. */
        creditiAParte?: CreditoAParte[];
        /** Il conto del palazzo, con la causale di serie; `null` se lo studio non l'ha ancora indicato. */
        comePagare?: ComePagare | null;
        /** Il bonifico del palazzo: il nome di chi paga e gli interni delle rate, per la matrice. */
        bonifico?: Bonifico | null;
        /** Il giorno del server, per «fra 15 giorni». */
        oggi?: string | null;
        /** Ci sono gestioni che si pagano a parte: il bollettino dice che è quello del palazzo. */
        conAParte?: boolean;
        /** Le rate di adesso si pagano tutte a parte (rilievo U5): il riquadro lo dice, al posto di «Niente da pagare adesso». */
        soloAParte?: boolean;
        /** Quanto resta da pagare senza un giorno di scadenza (il conguaglio di un passaggio): non è in nessun bollettino, e il riquadro vuoto lo dice. */
        senzaGiorno?: number;
    }>(),
    {
        poi: () => [],
        segnalazioni: true,
        creditiAParte: () => [],
        comePagare: null,
        bonifico: null,
        oggi: null,
        conAParte: false,
        soloAParte: false,
        senzaGiorno: 0,
    },
);

const emit = defineEmits<{
    /** Il pulsante del bollettino, di «Aggiungile» o del cassetto: la pagina apre la finestra con le rate di serie. */
    bonifico: [];
}>();

const { euro } = useCurrencyFormatter();

const vuoto = computed(() => props.elenco.rate.length === 0);
const conLaCifra = computed(() => props.elenco.cifra !== undefined);
// Le rate che dal portale non si segnalano sono fuori dalla cifra del server: se c'è altro lo dice il piede, se restano solo loro la cifra è la loro e il
// bollettino dice di chiedere allo studio. Mai «Da versare € 0,00» a chi ha delle rate da pagare.
const fuori = computed(() => (conLaCifra.value ? rateFuoriDallaCifra(props.elenco.rate) : []));
const soloFuori = computed(() => soloRateFuori(props.elenco));
const cifra = computed(() => (soloFuori.value ? sommaDaVersare(fuori.value) : (props.elenco.cifra ?? 0)));
const rateDellaCifra = computed(() => (soloFuori.value ? fuori.value : props.elenco.rate.filter((r) => r.di_serie)));

// Il credito della frase è quello delle gestioni che hanno rate nell'elenco (decisione 1554 (4)): il credito di una gestione copre solo le sue rate.
const fraseDelCredito = computed(() => {
    const credito = props.elenco.credito ?? props.credito;
    if (props.elenco.copre === null || credito <= 0) {
        return null;
    }
    const tutto = props.elenco.copre === 'tutto';
    if (props.elenco.gestione) {
        return trans(
            tutto ? 'portale.posizione.da_pagare_adesso.credito_copre_gestione' : 'portale.posizione.da_pagare_adesso.credito_in_parte_gestione',
            { importo: euro(credito), gestione: props.elenco.gestione },
        );
    }

    return trans(tutto ? 'portale.posizione.da_pagare_adesso.credito_copre' : 'portale.posizione.da_pagare_adesso.credito_in_parte', {
        importo: euro(credito),
    });
});

const fraseDelleFuori = computed(() =>
    fuori.value.length === 0 || soloFuori.value
        ? null
        : transChoice('portale.bonifico.fuori_dalla_cifra', fuori.value.length, {
              rata: fuori.value[0].titolo,
              importo: euro(sommaDaVersare(fuori.value)),
          }),
);

// Il credito paga tutte le rate di serie (decisione 1614): le loro sigle dal server, e niente dati della banca. Se resta una rata fuori dalla cifra la
// frase non dice «Non devi versare niente».
const sigleDelCredito = computed(() => (conLaCifra.value && cifra.value === 0 ? (props.elenco.paga_il_credito ?? []) : []));
const fraseDelCreditoChePaga = computed(() =>
    sigleDelCredito.value.length === 0
        ? null
        : transChoice(
              fuori.value.length > 0
                  ? 'portale.bonifico.credito_paga_e_fuori'
                  : props.segnalazioni === false
                    ? 'portale.bonifico.credito_paga_senza_richiesta'
                    : 'portale.bonifico.credito_paga',
              sigleDelCredito.value.length,
              {
                  rate: unisciAllItaliana(sigleDelCredito.value),
              },
          ),
);

/**
 * La frase di ogni segnalazione in verifica: «Il bonifico di € 94,95 del 20/12 è in verifica: lo studio lo registra.» La richiesta «Usa il credito» non
 * è un bonifico (rilievo V1): «Hai chiesto allo studio di usare il credito per la rata 1: la registra lui.»
 */
const bonificiInVerifica = computed(() =>
    (props.elenco.in_verifica ?? []).map((v) =>
        v.credito
            ? transChoice('portale.bonifico.credito_in_verifica', (v.rate ?? []).length || v.numero_rate, { rate: unisciAllItaliana(v.rate ?? []) })
            : trans('portale.bonifico.in_verifica', { importo: euro(v.importo), giorno: v.giorno ? giornoCorto(v.giorno) : '' }),
    ),
);

// Tutte le rate della cifra sono già segnalate (scena 6, la seconda): € 0,00, il badge «In verifica», niente pulsante.
const tuttoSegnalato = computed(
    () =>
        conLaCifra.value &&
        !soloFuori.value &&
        cifra.value === 0 &&
        (props.elenco.numero_rate ?? 0) === 0 &&
        (props.elenco.in_verifica ?? []).length > 0,
);
// Il credito copre tutto l'elenco e lo studio lo compensa da sé (decisione 1536): niente bonifico e niente pulsante, la frase del credito nel bollettino.
const creditoNelBollettino = computed(
    () =>
        conLaCifra.value &&
        cifra.value === 0 &&
        (props.elenco.numero_rate ?? 0) === 0 &&
        sigleDelCredito.value.length === 0 &&
        !tuttoSegnalato.value &&
        fraseDelCredito.value !== null,
);
const campi = computed(
    () => !soloFuori.value && (cifra.value > 0 || (sigleDelCredito.value.length === 0 && !tuttoSegnalato.value && !creditoNelBollettino.value)),
);

const pulsante = computed(() =>
    props.segnalazioni !== false && (props.elenco.numero_rate ?? 0) > 0
        ? sigleDelCredito.value.length > 0
            ? { azione: 'chiedi-il-credito' as const, testo: trans('portale.bonifico.chiedi_il_credito') }
            : { azione: 'ho-fatto-il-bonifico' as const, testo: trans('portale.rate.segnala') }
        : null,
);

const titolo = computed(() =>
    campi.value || tuttoSegnalato.value || soloFuori.value
        ? trans(props.conAParte ? 'portale.bonifico.modulo_palazzo' : 'portale.bonifico.modulo')
        : trans('portale.bonifico.niente_bonifico'),
);

const messaggi = computed<MessaggioDelModulo[]>(() => {
    if (soloFuori.value) {
        return [{ campo: 'non-si-segnala', testo: transChoice('portale.bonifico.solo_fuori', fuori.value.length), tono: 'neutro', icona: 'info' }];
    }
    if (fraseDelCreditoChePaga.value) {
        return [
            { campo: 'paga-il-credito', testo: fraseDelCreditoChePaga.value, tono: 'positivo', icona: 'spunta' },
            ...(fraseDelleFuori.value ? [{ campo: 'non-si-segnala', testo: fraseDelleFuori.value, tono: 'neutro' as const, icona: 'info' as const }] : []),
        ];
    }
    if (tuttoSegnalato.value) {
        return bonificiInVerifica.value.map((testo) => ({ campo: 'bonifico-in-verifica', testo, tono: 'neutro', icona: 'orologio' }));
    }
    if (creditoNelBollettino.value && fraseDelCredito.value) {
        return [{ campo: 'credito', testo: fraseDelCredito.value, tono: 'positivo', icona: 'spunta' }];
    }

    return [];
});

// La matrice fa il conto in chiaro (scena 4): le rate di serie, meno il credito che le paga adesso, è la cifra. Un bonifico segnalato si legge a parte,
// con il suo giorno (scena 6); la parte già segnalata di una rata che si paga per il resto si toglie dalla cifra (Coda 1219).
const contoDellaMatrice = computed<RigaDelContoDellaMatrice[]>(() => {
    const ora = soloFuori.value ? creditoSulleRateFuori(props.elenco.rate) : (props.elenco.dal_credito_ora ?? 0);

    return vociDellaMatrice(
        cifra.value,
        conLaCifra.value ? ora : 0,
        conLaCifra.value ? sommaGiaSegnalata(rateDellaCifra.value) : 0,
        tuttoSegnalato.value ? [] : (props.elenco.in_verifica ?? []),
    ).map(({ giorno, ...voce }) => ({ ...voce, etichetta: etichettaDellaVoce(voce.chiave, giorno) }));
});

// Chi paga e i suoi interni, dal bonifico del palazzo: il nome della causale e gli interni delle rate dell'elenco. Senza il bonifico, la riga non c'è.
const nome = computed(() => props.bonifico?.causale.nome?.trim() || null);
const interni = computed(() => {
    const righe = new Set(props.elenco.rate.map((r) => r.id));

    return interniDelleRate(props.bonifico, (r) => righe.has(`rata-${r.rata_id}`));
});

const conto = computed(() => contoDellaTabella(props.elenco));

/**
 * «Poi, entro il 15/02: Rata F2 · Lavori facciata 2026, € 250,00. La puoi aggiungere nel bonifico.»: le rate del primo giorno dopo la finestra. Senza il
 * pulsante (tutto segnalato, il credito che copre, le segnalazioni spente) la frase si ferma al giorno e alla cifra.
 */
const poiDelGiorno = computed(() => {
    const dopo = props.poi.filter((r) => r.scadenza !== null);
    if (dopo.length === 0) {
        return null;
    }
    const giorno = dopo.map((r) => r.scadenza as string).sort()[0];
    const delGiorno = dopo.filter((r) => r.scadenza === giorno);
    const importo = euro(delGiorno.reduce((somma, r) => somma + r.da_versare, 0));

    const frase =
        delGiorno.length === 1
            ? trans('portale.bonifico.poi_entro', { giorno: giornoCorto(giorno), rata: delGiorno[0].titolo, importo })
            : transChoice('portale.bonifico.poi_entro_piu', delGiorno.length, { giorno: giornoCorto(giorno), importo });

    return {
        quante: delGiorno.length,
        frase: pulsante.value ? `${frase} ${transChoice('portale.bonifico.poi_la_puoi_aggiungere', delGiorno.length)}` : frase,
    };
});

// Il credito a parte (decisione 1614, spento): «Il tuo credito: € 30,00 sulla gestione «Gestione ordinaria 2026-2027». Come usarlo lo decide lo studio.»
const frasiDelCreditoAParte = computed(() =>
    props.creditiAParte.map((c) =>
        c.gestione
            ? trans('portale.bonifico.credito_a_parte', { importo: euro(c.importo), gestione: c.gestione })
            : trans('portale.bonifico.credito_a_parte_semplice', { importo: euro(c.importo) }),
    ),
);

// Sotto la tabella: la frase del credito (non quando il credito paga tutto, che lo dice il bollettino), il credito a parte e i bonifici in verifica.
const fraseDelCreditoNelPiede = computed(() => (sigleDelCredito.value.length === 0 && !creditoNelBollettino.value ? fraseDelCredito.value : null));
const verificheNelPiede = computed(() => (tuttoSegnalato.value ? [] : bonificiInVerifica.value));
// La rata fuori dalla cifra: nel piede, o nel bollettino quando il credito paga tutto il resto e lì non c'è un bonifico da fare.
const fraseDelleFuoriNelPiede = computed(() => (fraseDelCreditoChePaga.value === null ? fraseDelleFuori.value : null));
const conPiede = computed(
    () =>
        fraseDelleFuoriNelPiede.value !== null ||
        poiDelGiorno.value !== null ||
        fraseDelCreditoNelPiede.value !== null ||
        frasiDelCreditoAParte.value.length > 0 ||
        verificheNelPiede.value.length > 0,
);

// L'IBAN in una riga, nel riquadro senza rate (scena 8) o con i dati di prima: per chi vuole versare un acconto. Non quando le rate di adesso si pagano
// tutte a parte: l'IBAN del palazzo subito sotto «si pagano sul conto della loro gestione, qui sotto» sarebbe quello sbagliato.
const conLaRigaDellIban = computed(() => props.comePagare !== null && !props.soloAParte && (vuoto.value || !conLaCifra.value));
const esitoIban = ref<boolean | null>(null);
async function copiaIban(): Promise<void> {
    if (props.comePagare?.iban) {
        esitoIban.value = await copiaNegliAppunti(props.comePagare.iban);
    }
}

const PULSANTE_CHIARO =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
</script>

<template>
    <div data-riquadro="da-pagare-adesso" class="@container flex min-w-0 flex-col gap-4">
        <div class="min-w-0">
            <h3 class="text-foreground text-[15px] font-semibold">{{ trans('portale.posizione.da_pagare_adesso.titolo') }}</h3>
            <p class="text-muted-foreground mt-0.5 text-[13px]">
                {{ trans(conLaCifra ? 'portale.bonifico.descrizione' : 'portale.posizione.da_pagare_adesso.descrizione') }}
            </p>
        </div>

        <template v-if="!vuoto">
            <ModuloDelBonifico
                v-if="conLaCifra"
                :cifra="cifra"
                :rate-della-cifra="rateDellaCifra"
                :entro="elenco.entro ?? null"
                :oggi="oggi"
                :sigle-del-credito="sigleDelCredito"
                :segnalate="tuttoSegnalato"
                :conto="contoDellaMatrice"
                :nome="nome"
                :interni="interni"
                :titolo="titolo"
                :dati-del-conto="comePagare ? { intestatario: comePagare.intestatario, iban: comePagare.iban, banca: comePagare.banca } : null"
                :causale="comePagare?.causale ?? null"
                :campi="campi"
                :messaggi="messaggi"
                :segnalazioni="segnalazioni"
                :pulsante="pulsante"
                @premi="emit('bonifico')"
            />

            <CheCosaPaghi :rate="elenco.rate" :conto="conto" :con-la-cifra="conLaCifra" :pulsante="pulsante" @bonifico="emit('bonifico')">
                <template v-if="conPiede" #piede>
                    <div v-if="poiDelGiorno" class="flex flex-col gap-2 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between">
                        <span data-campo="poi" class="text-muted-foreground min-w-0">{{ poiDelGiorno.frase }}</span>
                        <button
                            v-if="pulsante"
                            type="button"
                            data-azione="aggiungi-rate"
                            :class="[PULSANTE_CHIARO, 'self-start @min-[640px]:self-auto']"
                            @click="emit('bonifico')"
                        >
                            {{ transChoice('portale.bonifico.aggiungile', poiDelGiorno.quante) }}
                        </button>
                    </div>
                    <span v-if="fraseDelleFuoriNelPiede" data-campo="fuori-dalla-cifra" class="text-foreground">{{ fraseDelleFuoriNelPiede }}</span>
                    <span v-if="fraseDelCreditoNelPiede" data-campo="credito" :class="['inline-flex items-start gap-1.5', classiDelTono('positivo')]">
                        <PiggyBank class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ fraseDelCreditoNelPiede }}</span>
                    </span>
                    <span
                        v-for="(frase, indice) in frasiDelCreditoAParte"
                        :key="`credito-a-parte-${indice}`"
                        data-campo="credito-a-parte"
                        :class="['inline-flex items-start gap-1.5', classiDelTono('positivo')]"
                    >
                        <PiggyBank class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ frase }}</span>
                    </span>
                    <span
                        v-for="(frase, indice) in verificheNelPiede"
                        :key="`verifica-${indice}`"
                        data-campo="bonifico-in-verifica"
                        class="text-muted-foreground"
                    >
                        {{ frase }}
                    </span>
                </template>
            </CheCosaPaghi>
        </template>

        <!-- Niente da pagare (scena 8): un riquadro basso con la spunta verde; l'IBAN resta in una riga. Con i dati di prima, solo la riga dell'IBAN. -->
        <div v-if="vuoto || conLaRigaDellIban" :data-vuoto="vuoto ? '' : null" class="border-border bg-card min-w-0 rounded-xl border">
            <div v-if="vuoto" class="flex items-center gap-4 px-[22px] py-6">
                <span
                    aria-hidden="true"
                    :class="[
                        'flex size-10 shrink-0 items-center justify-center rounded-full border',
                        soloAParte
                            ? 'border-border bg-muted/60 text-muted-foreground'
                            : coloriDelBollettino('vuoto'),
                    ]"
                >
                    <component :is="soloAParte ? Info : Check" class="size-[18px]" />
                </span>
                <div class="min-w-0">
                    <p v-if="soloAParte" data-campo="solo-a-parte" class="text-foreground text-sm font-medium">
                        {{ trans('portale.come_pagare.solo_a_parte') }}
                    </p>
                    <template v-else>
                        <p data-campo="titolo" class="text-foreground text-[15px] font-semibold">
                            {{ trans('portale.posizione.da_pagare_adesso.vuoto_titolo') }}
                        </p>
                        <p data-campo="testo" class="text-muted-foreground mt-0.5 text-[13px]">
                            {{ trans('portale.posizione.da_pagare_adesso.vuoto_testo') }}
                        </p>
                    </template>
                    <!-- Il bonifico segnalato per una rata che non c'è più (portata nel saldo da «Approva»): lo studio non l'ha ancora registrato (Coda 1219). -->
                    <p
                        v-for="(frase, indice) in bonificiInVerifica"
                        :key="`in-verifica-vuoto-${indice}`"
                        data-campo="bonifico-in-verifica"
                        class="text-foreground mt-1 text-[13px]"
                    >
                        {{ frase }}
                    </p>
                    <p v-if="senzaGiorno > 0" data-campo="senza-giorno" class="text-foreground mt-1 text-[13px]">
                        {{ trans('portale.posizione.da_pagare_adesso.vuoto_senza_giorno', { importo: euro(senzaGiorno) }) }}
                    </p>
                </div>
            </div>
            <div
                v-if="conLaRigaDellIban && comePagare"
                data-campo="riga-dell-iban"
                :class="[
                    'text-muted-foreground flex flex-wrap items-center gap-x-2 gap-y-1 px-[22px] py-2.5 text-[13px]',
                    vuoto ? 'border-border border-t' : '',
                ]"
            >
                <span>{{ trans('portale.posizione.da_pagare_adesso.iban_se_serve') }}</span>
                <b data-campo="iban" class="text-foreground font-semibold tracking-[.03em] wrap-anywhere">{{ comePagare.iban }}</b>
                <button
                    type="button"
                    data-azione="copia-iban"
                    class="bg-card text-foreground hover:bg-muted/60 inline-flex size-[26px] shrink-0 cursor-pointer items-center justify-center rounded-md border border-neutral-300 shadow-2xs transition-colors dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    :aria-label="trans('portale.come_pagare.copia')"
                    :title="trans('portale.come_pagare.copia')"
                    @click="copiaIban"
                >
                    <Copy aria-hidden="true" class="size-3.5 shrink-0" />
                </button>
                <span
                    v-if="esitoIban !== null"
                    :data-esito="esitoIban ? 'copiata' : 'non-copiata'"
                    role="status"
                    :class="['basis-full text-xs font-medium', classiDelTono(esitoIban ? 'positivo' : 'critico')]"
                >
                    {{ trans(testoDellaCopia('iban', esitoIban)) }}
                </span>
            </div>
            <div v-if="vuoto && frasiDelCreditoAParte.length > 0" class="border-border flex flex-col gap-1.5 border-t px-[22px] py-2.5 text-[13px]">
                <span
                    v-for="(frase, indice) in frasiDelCreditoAParte"
                    :key="`credito-a-parte-vuoto-${indice}`"
                    data-campo="credito-a-parte"
                    :class="['inline-flex items-start gap-1.5', classiDelTono('positivo')]"
                >
                    <PiggyBank class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ frase }}</span>
                </span>
            </div>
        </div>
    </div>
</template>
