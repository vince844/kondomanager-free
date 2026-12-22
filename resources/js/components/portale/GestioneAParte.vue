<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ModuloDelBonifico from '@/components/portale/ModuloDelBonifico.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import {
    creditoSulleRateFuori,
    interniDelleRate,
    rateFuoriDallaCifra,
    sommaDaVersare,
    sommaGiaSegnalata,
    vociDellaMatrice,
    type MessaggioDelModulo,
    type RigaDelContoDellaMatrice,
} from '@/lib/portale/bollettino';
import { unisciAllItaliana } from '@/lib/portale/bonifico';
import { giornoCorto } from '@/lib/portale/casa';
import { etichettaDellaVoce } from '@/lib/portale/vociDelBollettino';
import type { Bonifico } from '@/types/portale';

// Una gestione che si paga a parte (1.13.0-beta.6, Coda 1054, decisione 1611 (3)): lo studio l'ha segnata nelle impostazioni del condominio, e ha il suo
// conto, la sua cifra e il suo bonifico; non entra mai nella cifra comune. Nella forma del bollettino (decisione 1630, scena 7) è un secondo modulo, più
// piccolo, sotto quello del palazzo: due bonifici, due moduli, e non ci si confonde sull'IBAN. Il caso: i lavori del tetto, con il conto loro, la rata T1
// da € 80,00 entro il 05/01/2027. Il credito che paga tutte le sue rate (decisione 1614): niente da copiare, e «Chiedi allo studio di usare il credito».
// Le segnalazioni spente (decisione 1615): nessun pulsante.
defineOptions({
    name: 'GestioneAParte',
});

const props = withDefaults(
    defineProps<{
        bonifico: Bonifico;
        /** «I condòmini possono segnalare i bonifici» (decisione 1615): spento, nessun pulsante. Di serie acceso. */
        segnalazioni?: boolean;
        /** Il giorno del server, per «fra 15 giorni». */
        oggi?: string | null;
    }>(),
    { segnalazioni: true, oggi: null },
);

const emit = defineEmits<{
    /** La segnalazione del bonifico di questa gestione: la pagina apre la finestra con le sue rate, passando la `chiave` del bonifico. */
    bonifico: [chiave: string];
}>();

const { euro } = useCurrencyFormatter();

const rateDiSerie = computed(() => props.bonifico.rate.filter((r) => r.di_serie));

// Le rate di adesso che dal portale non si segnalano, come in «Da pagare adesso»: fuori dalla cifra, e la pagina lo dice.
const nellaFinestra = computed(() => props.bonifico.rate.filter((r) => r.nella_finestra));
const fuori = computed(() => rateFuoriDallaCifra(nellaFinestra.value));
const nienteDiSerie = computed(() => props.bonifico.cifra === 0 && props.bonifico.numero_rate === 0);
const soloFuori = computed(() => nienteDiSerie.value && fuori.value.length > 0);
const cifra = computed(() => (soloFuori.value ? sommaDaVersare(fuori.value) : props.bonifico.cifra));

// Il credito paga tutte le rate di serie della gestione (decisione 1614).
const sigleDelCredito = computed(() => (props.bonifico.cifra === 0 ? (props.bonifico.paga_il_credito ?? []) : []));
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

// Tutte le sue rate sono già segnalate: € 0,00, il badge «In verifica», niente pulsante. Si guardano le rate, non `in_verifica`: una segnalazione fatta
// prima che lo studio mettesse la gestione «a parte» la dice il bonifico del palazzo, e qui restavano € 0,00 e un IBAN da copiare.
const rateSegnalate = computed(() => nellaFinestra.value.filter((r) => r.segnalazione === 'in_verifica'));
const segnalate = computed(() => nienteDiSerie.value && !soloFuori.value && (props.bonifico.in_verifica.length > 0 || rateSegnalate.value.length > 0));
const giaDettaDalPalazzo = computed(() => segnalate.value && props.bonifico.in_verifica.length === 0);

// Il credito della gestione copre tutte le sue rate, e lo studio lo compensa da sé (decisione 1536): niente bonifico e niente da copiare.
const coperte = computed(() =>
    nienteDiSerie.value && !soloFuori.value && !segnalate.value
        ? (nellaFinestra.value.length > 0 ? nellaFinestra.value : props.bonifico.rate).filter((r) => r.coperta).map((r) => r.sigla)
        : [],
);

// La richiesta «Usa il credito» non è un bonifico (rilievo V1 della tappa 5): «Hai chiesto allo studio di usare il credito per la rata L1: la registra lui.»
const inVerifica = computed(() =>
    props.bonifico.in_verifica.map((v) =>
        v.credito
            ? transChoice('portale.bonifico.credito_in_verifica', (v.rate ?? []).length || v.numero_rate, { rate: unisciAllItaliana(v.rate ?? []) })
            : trans('portale.bonifico.in_verifica', { importo: euro(v.importo), giorno: v.giorno ? giornoCorto(v.giorno) : '' }),
    ),
);

const messaggi = computed<MessaggioDelModulo[]>(() => [
    ...(fraseDelCreditoChePaga.value
        ? [{ campo: 'paga-il-credito', testo: fraseDelCreditoChePaga.value, tono: 'positivo' as const, icona: 'spunta' as const }]
        : []),
    ...(coperte.value.length > 0
        ? [
              {
                  campo: 'credito',
                  testo: transChoice('portale.bonifico.credito_copre_a_parte', coperte.value.length, { rate: unisciAllItaliana(coperte.value) }),
                  tono: 'positivo' as const,
                  icona: 'spunta' as const,
              },
          ]
        : []),
    ...(fuori.value.length > 0
        ? [
              {
                  campo: 'non-si-segnala',
                  testo: soloFuori.value
                      ? transChoice('portale.bonifico.solo_fuori', fuori.value.length)
                      : transChoice('portale.bonifico.fuori_dalla_cifra', fuori.value.length, {
                            rata: fuori.value[0].titolo,
                            importo: euro(sommaDaVersare(fuori.value)),
                        }),
                  tono: 'neutro' as const,
                  icona: 'info' as const,
              },
          ]
        : []),
    ...inVerifica.value.map((testo) => ({ campo: 'bonifico-in-verifica', testo, tono: 'neutro' as const, icona: 'orologio' as const })),
    ...(giaDettaDalPalazzo.value
        ? [
              {
                  campo: 'bonifico-in-verifica',
                  testo: transChoice('portale.bonifico.gia_segnalate', rateSegnalate.value.length, {
                      rate: unisciAllItaliana(rateSegnalate.value.map((r) => r.sigla)),
                  }),
                  tono: 'neutro' as const,
                  icona: 'orologio' as const,
              },
          ]
        : []),
]);

const conto = computed<RigaDelContoDellaMatrice[]>(() => {
    const ora = soloFuori.value ? creditoSulleRateFuori(nellaFinestra.value) : rateDiSerie.value.reduce((somma, r) => somma + r.dal_credito_ora, 0);
    const segnalato = sommaGiaSegnalata(soloFuori.value ? fuori.value : rateDiSerie.value);

    return vociDellaMatrice(cifra.value, ora, segnalato, segnalate.value ? [] : props.bonifico.in_verifica).map(({ giorno, ...voce }) => ({
        ...voce,
        etichetta: etichettaDellaVoce(voce.chiave, giorno),
    }));
});

const interni = computed(() => interniDelleRate(props.bonifico, (r) => r.nella_finestra));

const pulsante = computed(() =>
    props.segnalazioni !== false && props.bonifico.numero_rate > 0
        ? sigleDelCredito.value.length > 0
            ? { azione: 'chiedi-il-credito' as const, testo: trans('portale.bonifico.chiedi_il_credito') }
            : { azione: 'ho-fatto-il-bonifico' as const, testo: trans('portale.rate.segnala') }
        : null,
);

const campi = computed(
    () => !soloFuori.value && (cifra.value > 0 || (sigleDelCredito.value.length === 0 && !segnalate.value && coperte.value.length === 0)),
);
const titolo = computed(() =>
    campi.value || segnalate.value || soloFuori.value
        ? trans('portale.bonifico.modulo_gestione', { gestione: props.bonifico.gestione ?? '' })
        : trans('portale.bonifico.niente_bonifico'),
);
</script>

<template>
    <div :data-riquadro="`a-parte-${bonifico.chiave}`" data-riquadro-a-parte class="flex min-w-0 flex-col gap-3">
        <div class="min-w-0">
            <h3 class="text-foreground flex flex-wrap items-center gap-2 text-[15px] font-semibold">
                <span data-campo="gestione">{{ bonifico.gestione }}</span>
                <BadgeElenco tono="grigio" data-badge="a-parte">{{ trans('portale.bonifico.a_parte') }}</BadgeElenco>
            </h3>
            <p class="text-muted-foreground mt-0.5 text-[13px]">{{ trans('portale.bonifico.a_parte_testo') }}</p>
        </div>

        <ModuloDelBonifico
            piccolo
            :cifra="cifra"
            :rate-della-cifra="soloFuori ? fuori : rateDiSerie"
            :entro="bonifico.entro"
            :oggi="oggi"
            :sigle-del-credito="sigleDelCredito"
            :segnalate="segnalate"
            :conto="conto"
            :nome="bonifico.causale.nome?.trim() || null"
            :interni="interni"
            :titolo="titolo"
            :dati-del-conto="bonifico.conto"
            :causale="bonifico.causale.testo || null"
            :campi="campi"
            :messaggi="messaggi"
            :segnalazioni="segnalazioni"
            :pulsante="pulsante"
            @premi="emit('bonifico', bonifico.chiave)"
        />
    </div>
</template>
