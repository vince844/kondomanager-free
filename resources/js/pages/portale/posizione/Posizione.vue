<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Building2, CalendarClock, Check, CreditCard, PiggyBank, Printer, Wallet } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import EventDetailsDialog from '@/components/eventi/EventDetailsDialog.vue';
import DaPagareAdesso from '@/components/portale/DaPagareAdesso.vue';
import FinestraDelBonifico from '@/components/portale/FinestraDelBonifico.vue';
import GestioneAParte from '@/components/portale/GestioneAParte.vue';
import GraficoDeiMesi from '@/components/portale/GraficoDeiMesi.vue';
import GuidaDellaPosizione from '@/components/portale/GuidaDellaPosizione.vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import PosizioneNonDisponibile from '@/components/portale/PosizioneNonDisponibile.vue';
import RateDellUnita from '@/components/portale/RateDellUnita.vue';
import VuotoNellaScheda from '@/components/portale/VuotoNellaScheda.vue';
import LegendaDelleRate from '@/components/portale/casa/LegendaDelleRate.vue';
import LineaDelleRate from '@/components/portale/casa/LineaDelleRate.vue';
import MenuDelPalazzo from '@/components/portale/casa/MenuDelPalazzo.vue';
import IntestazionePortale from '@/components/portale/telaio/IntestazionePortale.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { useSceltaDelPalazzo } from '@/composables/useSceltaDelPalazzo';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { bonificoDellaRata, gruppiDelBonifico, indirizzoSenzaBonifico } from '@/lib/portale/bonifico';
import { classiDelTono, giornoInItaliano, promemoriaDellaPagina, rateAccorpate } from '@/lib/portale/posizione';
import type { Bonifico, MotivoSenzaCifre, PaginaPosizione, Riepilogo } from '@/types/portale';

defineOptions({
    name: 'Posizione',
});

const props = defineProps<PaginaPosizione>();

const guidaAperta = ref(false);
const promemoriaId = ref<number | null>(null);
const finestraAperta = ref(false);

const { euro } = useCurrencyFormatter();

const piuPalazzi = computed(() => props.palazzi.length > 1);

const palazzoScelto = computed(() => (props.scelto === null ? null : (props.palazzi.find((p) => p.id === props.scelto) ?? null)));

const nomePalazzoScelto = computed<string | null>(() => {
    if (props.scelto === null) {
        return null;
    }

    return props.posizione?.palazzo.nome ?? palazzoScelto.value?.nome ?? null;
});

// Il cambio di palazzo dal menu, col precaricamento di Inertia: lo stesso della Casa (`useSceltaDelPalazzo`).
const { cambiaPalazzo, preparaPalazzo } = useSceltaDelPalazzo('user.posizione');

const sottotitoloPagina = computed<string | undefined>(() => {
    if (props.posizione?.palazzo.riepilogo) {
        return trans('portale.posizione.sottotitolo', {
            palazzo: props.posizione.palazzo.nome,
            giorno: giornoInItaliano(props.posizione.palazzo.riepilogo.alla),
        });
    }

    return undefined;
});

const rateComuni = computed(() => rateAccorpate(props.posizione?.unita ?? []));

const promemoriaSelezionato = computed(() =>
    promemoriaDellaPagina(props.posizione?.unita ?? [], promemoriaId.value),
);

function apriPromemoria(id: number): void {
    promemoriaId.value = id;
    finestraAperta.value = true;
}

// La cifra unica (1.13.0-beta.6, Coda 1054): il bonifico del palazzo e quelli delle gestioni a parte, dal server.
const bonifici = computed<Bonifico[]>(() => props.posizione?.bonifici ?? []);
const bonificoDelPalazzo = computed<Bonifico | null>(() => bonifici.value.find((b) => !b.a_parte) ?? null);
const bonificiAParte = computed<Bonifico[]>(() => bonifici.value.filter((b) => b.a_parte));
// Una rata di una gestione che si paga a parte nella linea (decisione 1611 (3)): il sottotitolo non dice più «tutte le gestioni insieme».
const scadenzeConAParte = computed(() => (props.posizione?.rate_grafico ?? []).some((p) => (p.parti ?? []).some((x) => x.a_parte)));
// Le rate che si possono aggiungere al bonifico del palazzo, per la frase «Poi, entro il 15/02…» sotto la cifra.
const rateDopo = computed(() => (bonificoDelPalazzo.value ? gruppiDelBonifico(bonificoDelPalazzo.value).da_aggiungere : []));

const bonificoAperto = ref<{ chiave: string; promemoria: number | null } | null>(null);
const finestraDelBonificoAperta = ref(false);
const bonificoDellaFinestra = computed<Bonifico | null>(() => bonifici.value.find((b) => b.chiave === bonificoAperto.value?.chiave) ?? null);

function apriBonifico(chiave: string, promemoria: number | null = null): void {
    bonificoAperto.value = { chiave, promemoria };
    finestraDelBonificoAperta.value = true;
}

// Il pulsante della segnalazione sulla riga di una rata (`portale.rate.segnala`): la finestra del suo bonifico con quella rata sola; se la rata non è in nessun bonifico (un dato di prima),
// il dettaglio di sempre.
function apriBonificoDellaRata(id: number): void {
    const bonifico = bonificoDellaRata(bonifici.value, id);
    if (bonifico) {
        apriBonifico(bonifico.chiave, id);
    } else {
        apriPromemoria(id);
    }
}

// Aperta la finestra da `?bonifico=`, l'indirizzo perde `bonifico` e la pagina `apri_bonifico` (rilievo U2 della tappa 5): una ricarica, un ritorno sulla
// pagina o la pagina montata di nuovo non riaprono la finestra. `router.replace` di Inertia cambia l'indirizzo e le props senza chiedere niente al server.
function togliBonificoDallIndirizzo(): void {
    const pulito = typeof window === 'undefined' ? null : indirizzoSenzaBonifico(window.location.href);
    if (pulito === null) {
        return;
    }
    router.replace({
        url: pulito,
        preserveScroll: true,
        preserveState: true,
        props: (pagina: Record<string, unknown>) => {
            const posizione = pagina.posizione as Record<string, unknown> | null | undefined;

            return posizione ? { ...pagina, posizione: { ...posizione, apri_bonifico: null } } : pagina;
        },
    } as never);
}

// Il server chiede di aprire la finestra (`?bonifico=<chiave>` dalla Casa, dall'agenda): una volta sola. Una ricarica con gli stessi dati (dopo l'invio)
// non la riapre, perché la firma `chiave:promemoria` non è cambiata; e l'indirizzo non ha più `bonifico`.
watch(
    () => (props.posizione?.apri_bonifico ? `${props.posizione.apri_bonifico.chiave}:${props.posizione.apri_bonifico.promemoria ?? ''}` : null),
    (firma) => {
        const richiesta = props.posizione?.apri_bonifico;
        if (firma === null || !richiesta) {
            return;
        }
        if (bonifici.value.some((b) => b.chiave === richiesta.chiave)) {
            apriBonifico(richiesta.chiave, richiesta.promemoria ?? null);
        }
        togliBonificoDallIndirizzo();
    },
    { immediate: true },
);

// Le due scelte dello studio (decisioni 1614 e 1615), accese di serie e con i dati di prima.
const segnalazioni = computed(() => props.posizione?.segnalazioni !== false);
const creditiAParte = computed(() => props.posizione?.crediti_a_parte ?? []);
// Le rate di adesso si pagano tutte a parte (rilievo U5): «Da pagare adesso» lo dice al posto di «Niente da pagare adesso», perché l'IBAN del palazzo
// non è quello di quelle rate. Il bollettino del palazzo ha i dati da copiare (decisione 1630): il riquadro «Come pagare» accanto non c'è più.
const soloAParte = computed(() => !!props.posizione?.da_pagare_adesso && props.posizione.da_pagare_adesso.rate.length === 0 && bonificiAParte.value.length > 0);

// Quanto resta da pagare senza un giorno di scadenza, per esempio il conguaglio di un passaggio (decisione 1513): è nella cifra grande in alto e
// nell'elenco delle rate, ma in nessun bollettino. Tobia: € 521,11 meno i € 96,25 delle rate, € 424,86. Con i dati di prima, senza i bonifici, non si dice niente.
const senzaGiorno = computed(() => {
    if (!props.posizione?.bonifici) {
        return 0;
    }
    const conIlGiorno = props.posizione.bonifici.flatMap((b) => b.rate).filter((r) => r.scadenza !== null);

    return Math.max(0, props.posizione.palazzo.riepilogo.da_pagare - conIlGiorno.reduce((somma, r) => somma + r.residuo, 0));
});

const motivoNonDisponibile = computed<MotivoSenzaCifre>(() => palazzoScelto.value?.motivo ?? 'senza_piano');

// La riga sotto la casella del credito (tappa 14, scelta D6): il credito al netto dello scaduto, dal server, solo quando lo copre tutto; quando ne
// copre una parte, lo dice. Gestione per gestione (decisione 1554 (4)): il netto del server è la somma di ogni gestione, il suo credito meno il suo
// scaduto, mai sotto zero. Se è il credito meno lo scaduto, ogni gestione copre il suo, e la riga è quella di prima; se resta un netto ma qualche
// gestione ha uno scaduto che il suo credito non copre, la riga lo dice «di ogni gestione» (Anna: € 500,00 sull'ordinaria e € 300,00 scaduti sui lavori,
// «€ 500,00 a tuo favore, al netto dello scaduto di ogni gestione», non più «€ 200,00 … al netto dello scaduto»); senza netto il credito ne copre una
// parte. Con una gestione sola le righe sono quelle di prima.
type RigaDelCredito =
    | { tipo: 'niente' | 'da_usare' }
    | { tipo: 'netto'; importo: number; perGestione: boolean }
    | { tipo: 'in_parte'; scaduto: number };

function rigaDelCredito(r: Riepilogo): RigaDelCredito {
    if (r.credito <= 0) {
        return { tipo: 'niente' };
    }
    if (r.scaduto <= 0) {
        return { tipo: 'da_usare' };
    }
    const netto = r.credito_netto ?? Math.max(0, r.credito - r.scaduto);
    if (netto === r.credito - r.scaduto) {
        return { tipo: 'netto', importo: netto, perGestione: false };
    }

    return netto > 0 ? { tipo: 'netto', importo: netto, perGestione: true } : { tipo: 'in_parte', scaduto: r.scaduto };
}

const rigaCredito = computed<RigaDelCredito | null>(() => {
    const r = props.posizione?.palazzo.riepilogo;

    return r ? rigaDelCredito(r) : null;
});
</script>

<template>
    <Head :title="trans('portale.posizione.titolo')" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="nomePalazzoScelto">

        <AvvisoDelPortale />

        <div class="flex flex-col gap-6">
            <section data-riga="intestazione">
                <IntestazionePortale
                    compatta
                    :titolo="trans('portale.posizione.titolo')"
                    :sottotitolo="sottotitoloPagina"
                    @guida="guidaAperta = true"
                >
                    <template #pulsanti>
                        <!-- Con più palazzi il menu del palazzo, come nella Casa, al posto delle schede dei palazzi: con tanti palazzi
                             le schede riempivano la pagina (Vincenzo, 18/12, decisione 1533). -->
                        <div v-if="piuPalazzi" class="w-full md:w-auto">
                            <MenuDelPalazzo :palazzi="palazzi" :scelto="scelto" @scelto="cambiaPalazzo" @prepara="preparaPalazzo" />
                        </div>
                        <a
                            v-if="posizione?.estratto_conto_url"
                            :href="posizione.estratto_conto_url"
                            target="_blank"
                            rel="noopener"
                            data-azione="stampa-estratto"
                            class="inline-flex h-8 flex-1 items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground whitespace-nowrap shadow-2xs transition-colors hover:bg-muted/60 md:h-[30px] md:flex-none dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                        >
                            <Printer class="size-3.5 shrink-0" />
                            <span>{{ trans('portale.posizione.stampa') }}</span>
                        </a>
                    </template>
                </IntestazionePortale>
            </section>

            <!-- I vuoti della pagina sono quelli delle schede dello studio e della Casa (decisione 1532). -->
            <div v-if="palazzi.length === 0" data-riga="nessun-palazzo" class="flex rounded-xl border border-border bg-card">
                <VuotoNellaScheda
                    :icona="Building2"
                    :titolo="trans('portale.posizione.nessun_palazzo_titolo')"
                    :testo="trans('portale.posizione.nessun_palazzo')"
                />
            </div>

            <template v-if="scelto !== null && posizione !== null && posizione.palazzo.riepilogo !== null">
                <section data-riga="cifre" class="grid grid-cols-2 gap-4 md:grid-cols-3">
                    <div
                        data-cifra="da-pagare"
                        class="min-w-0 rounded-xl border border-border bg-card p-3 sm:px-4 sm:py-3.5"
                    >
                        <div class="flex items-center gap-1.5 text-[13px] font-medium text-muted-foreground">
                            <CreditCard class="hidden size-3.5 shrink-0 sm:block" />
                            <span>{{ trans('portale.posizione.cifre.da_pagare') }}</span>
                        </div>
                        <div
                            :class="[
                                'mt-1.5 text-xl leading-tight font-bold tracking-tight tabular-nums sm:text-2xl',
                                posizione.palazzo.riepilogo.da_pagare === 0
                                    ? 'text-muted-foreground'
                                    : 'text-foreground',
                            ]"
                        >
                            <ImportoEuro :centesimi="posizione.palazzo.riepilogo.da_pagare" />
                        </div>
                        <div class="mt-0.5 text-[13px] text-muted-foreground">
                            <!-- «di cui € 1,09 scaduto, da 30 giorni» (bozza P4): lo scaduto sta qui, la sua casella non c'è più. -->
                            <template v-if="posizione.palazzo.riepilogo.scaduto > 0">
                                {{ trans('portale.posizione.cifre.scaduto_di_cui') }}
                                <span data-campo="scaduto" :class="['font-medium', classiDelTono('critico')]">{{
                                    trans('portale.posizione.cifre.scaduto_importo', { importo: euro(posizione.palazzo.riepilogo.scaduto) })
                                }}</span><template v-if="posizione.palazzo.riepilogo.giorni_ritardo !== null">{{
                                    transChoice('portale.posizione.cifre.scaduto_da_giorni', posizione.palazzo.riepilogo.giorni_ritardo)
                                }}</template>
                            </template>
                            <template
                                v-else-if="
                                    posizione.palazzo.riepilogo.prossima_rata &&
                                    posizione.palazzo.riepilogo.prossima_rata.emessa
                                "
                            >
                                {{
                                    trans(
                                        posizione.palazzo.riepilogo.prossima_rata.scaduta
                                            ? 'portale.posizione.cifre.da_pagare_scaduta'
                                            : 'portale.posizione.cifre.da_pagare_nota',
                                        {
                                            rata: posizione.palazzo.riepilogo.prossima_rata.titolo,
                                            giorno: giornoInItaliano(posizione.palazzo.riepilogo.prossima_rata.scadenza),
                                        },
                                    )
                                }}
                            </template>
                            <!-- Un conguaglio del passaggio, o un debito non ancora in una rata, è da pagare senza essere una rata: sotto la cifra niente `nessuna_rata`. -->
                            <template v-else-if="posizione.palazzo.riepilogo.da_pagare === 0">
                                {{ trans('portale.riepilogo.nessuna_rata') }}
                            </template>
                        </div>
                    </div>

                    <div
                        data-cifra="credito"
                        class="min-w-0 rounded-xl border border-border bg-card p-3 sm:px-4 sm:py-3.5"
                    >
                        <div class="flex items-center gap-1.5 text-[13px] font-medium text-muted-foreground">
                            <PiggyBank class="hidden size-3.5 shrink-0 sm:block" />
                            <span>{{ trans('portale.posizione.cifre.credito') }}</span>
                        </div>
                        <div
                            :class="[
                                'mt-1.5 text-xl leading-tight font-bold tracking-tight tabular-nums sm:text-2xl',
                                posizione.palazzo.riepilogo.credito === 0
                                    ? 'text-muted-foreground'
                                    : 'text-foreground',
                            ]"
                        >
                            <ImportoEuro :centesimi="posizione.palazzo.riepilogo.credito" />
                        </div>
                        <div v-if="rigaCredito" :data-riga-credito="rigaCredito.tipo" class="mt-0.5 text-[13px] text-muted-foreground">
                            <template v-if="rigaCredito.tipo === 'netto'">
                                <span data-campo="credito-netto" :class="['font-medium', classiDelTono('positivo')]">{{
                                    trans('portale.posizione.cifre.credito_netto', { importo: euro(rigaCredito.importo) })
                                }}</span>{{
                                    trans(rigaCredito.perGestione ? 'portale.posizione.cifre.credito_netto_nota_gestioni' : 'portale.posizione.cifre.credito_netto_nota')
                                }}
                            </template>
                            <template v-else-if="rigaCredito.tipo === 'in_parte'">
                                {{ trans('portale.posizione.cifre.credito_in_parte', { importo: euro(rigaCredito.scaduto) }) }}
                            </template>
                            <!-- Il credito spento (decisione 1614): lo usa lo studio, non le prossime rate da sole. -->
                            <template v-else-if="rigaCredito.tipo === 'da_usare' && posizione.usa_credito === false">
                                {{ trans('portale.rate.credito_lo_usa_lo_studio') }}
                            </template>
                            <template v-else-if="rigaCredito.tipo === 'da_usare'">
                                {{ trans('portale.posizione.cifre.credito_da_usare') }}
                            </template>
                            <template v-else>
                                {{ trans('portale.posizione.cifre.credito_niente') }}
                            </template>
                        </div>
                    </div>

                    <!-- Al telefono le prime due cifre stanno affiancate e il versato prende la riga intera. -->
                    <div
                        data-cifra="versato"
                        class="col-span-2 min-w-0 rounded-xl border border-border bg-card p-3 sm:px-4 sm:py-3.5 md:col-span-1"
                    >
                        <div class="flex items-center gap-1.5 text-[13px] font-medium text-muted-foreground">
                            <Check class="hidden size-3.5 shrink-0 sm:block" />
                            <span>{{ trans('portale.posizione.cifre.versato', { anno: posizione.anno }) }}</span>
                        </div>
                        <div
                            :class="[
                                'mt-1.5 text-xl leading-tight font-bold tracking-tight tabular-nums sm:text-2xl',
                                posizione.versato_anno === 0 ? 'text-muted-foreground' : 'text-foreground',
                            ]"
                        >
                            <ImportoEuro :centesimi="posizione.versato_anno" />
                        </div>
                        <div class="mt-0.5 text-[13px] text-muted-foreground">
                            {{
                                transChoice('portale.posizione.cifre.versato_nota', posizione.versamenti.length, {
                                    giorno: giornoInItaliano(posizione.versamenti[0]?.giorno),
                                })
                            }}
                        </div>
                    </div>
                </section>

                <!-- Il bollettino del palazzo e «Che cosa paghi» (decisione 1630): tutta la riga, con i dati del bonifico dentro il bollettino. -->
                <section v-if="posizione.da_pagare_adesso" data-riga="da-fare-e-pagare" class="flex flex-col gap-4">
                    <DaPagareAdesso
                        :elenco="posizione.da_pagare_adesso"
                        :credito="posizione.palazzo.riepilogo.credito"
                        :poi="rateDopo"
                        :segnalazioni="segnalazioni"
                        :crediti-a-parte="creditiAParte"
                        :come-pagare="posizione.come_pagare"
                        :bonifico="bonificoDelPalazzo"
                        :oggi="posizione.palazzo.riepilogo.alla"
                        :con-a-parte="bonificiAParte.length > 0"
                        :solo-a-parte="soloAParte"
                        :senza-giorno="senzaGiorno"
                        @bonifico="apriBonifico(bonificoDelPalazzo?.chiave ?? 'palazzo')"
                    />
                </section>

                <!-- Le gestioni che lo studio fa pagare a parte: ognuna ha il suo conto, la sua cifra e il suo bonifico; non entrano nella cifra comune. -->
                <!-- Nella forma del bollettino ognuna è un secondo modulo, più piccolo, sotto quello del palazzo (decisione 1630, scena 7). -->
                <section v-if="bonificiAParte.length > 0" data-riga="a-parte" class="flex flex-col gap-6">
                    <GestioneAParte
                        v-for="b in bonificiAParte"
                        :key="b.chiave"
                        :bonifico="b"
                        :segnalazioni="segnalazioni"
                        :oggi="posizione.palazzo.riepilogo.alla"
                        @bonifico="apriBonifico"
                    />
                </section>

                <section data-riga="scadenze">
                    <div data-riquadro="scadenze" class="flex min-w-0 flex-col rounded-xl border border-border bg-card">
                        <div class="flex items-start justify-between gap-3 border-b border-border/60 px-[18px] py-3.5">
                            <div class="min-w-0">
                                <h3 class="text-[15px] font-semibold text-foreground">
                                    {{ trans('portale.posizione.scadenze.titolo') }}
                                </h3>
                                <p class="mt-0.5 text-[13px] text-muted-foreground">
                                    {{ trans(scadenzeConAParte ? 'portale.posizione.scadenze.descrizione_a_parte' : 'portale.posizione.scadenze.descrizione') }}
                                </p>
                            </div>
                            <BadgeElenco tono="neutro" data-badge="anno" class="tabular-nums">{{ posizione.anno }}</BadgeElenco>
                        </div>
                        <div class="px-[18px] pt-1 pb-3.5">
                            <!-- La linea della Casa, senza il suo filetto in cima: qui è già la sola cosa della scheda. -->
                            <LineaDelleRate
                                v-if="(posizione.rate_grafico ?? []).length > 0"
                                :rate="posizione.rate_grafico ?? []"
                                :oggi="posizione.palazzo.riepilogo.alla"
                                :credito="posizione.palazzo.riepilogo.credito"
                                :scaduto="posizione.palazzo.riepilogo.scaduto"
                                :credito-netto="posizione.palazzo.riepilogo.credito_netto ?? null"
                                class="mt-0! border-t-0! pt-0!"
                            />
                            <VuotoNellaScheda
                                v-else
                                data-vuoto="scadenze"
                                class="p-0!"
                                :icona="CalendarClock"
                                :titolo="trans('portale.posizione.scadenze.nessuna')"
                            />
                            <LegendaDelleRate :rate="posizione.rate_grafico ?? []" class="mt-4 border-t border-border/60 pt-3" />
                        </div>
                    </div>
                </section>

                <section data-riga="rate" class="flex flex-col gap-4">
                    <RateDellUnita
                        v-if="rateComuni"
                        :key="`insieme-${posizione.palazzo.id}`"
                        :unita="rateComuni"
                        accorpata
                        :differenza="posizione.differenza_versato ?? null"
                        :anno="posizione.anno"
                        @promemoria="apriPromemoria"
                        @bonifico="apriBonificoDellaRata"
                    />
                    <template v-else>
                        <RateDellUnita
                            v-for="(unita, indice) in posizione.unita"
                            :key="`${posizione.palazzo.id}-${unita.id}`"
                            :unita="unita"
                            :sola="posizione.unita.length === 1"
                            :differenza="indice === posizione.unita.length - 1 ? (posizione.differenza_versato ?? null) : null"
                            :anno="posizione.anno"
                            @promemoria="apriPromemoria"
                            @bonifico="apriBonificoDellaRata"
                        />
                    </template>
                </section>

                <section data-riga="versamenti" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div
                        data-riquadro="versamenti"
                        class="flex h-full min-w-0 flex-col rounded-xl border border-border bg-card"
                    >
                        <div class="border-b border-border/60 px-[18px] py-3.5">
                            <h3 class="text-[15px] font-semibold text-foreground">
                                {{ trans('portale.versamenti.titolo') }}
                            </h3>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                {{ trans('portale.versamenti.descrizione') }}
                            </p>
                        </div>

                        <div v-if="posizione.versamenti.length > 0" class="flex flex-col">
                            <div
                                v-for="versamento in posizione.versamenti"
                                :key="versamento.id"
                                :data-versamento="versamento.id"
                                class="grid grid-cols-[1fr_auto] items-center gap-x-2.5 gap-y-1 border-t border-border/60 px-[18px] py-3 text-[13px] first:border-t-0 sm:grid-cols-[96px_minmax(0,1fr)_110px_80px] sm:gap-2.5"
                            >
                                <span class="order-1 text-foreground tabular-nums sm:order-none">
                                    {{ giornoInItaliano(versamento.giorno) }}
                                </span>
                                <span class="order-3 min-w-0 break-words text-muted-foreground sm:order-none sm:text-foreground">
                                    {{ versamento.descrizione }}
                                    <span v-if="versamento.tipo === 'compensazione'" data-campo="compensazione-aiuto" class="mt-0.5 block text-xs text-muted-foreground">
                                        {{ trans('portale.versamenti.compensazione_aiuto') }}
                                    </span>
                                </span>
                                <span class="order-2 text-right font-medium text-foreground tabular-nums sm:order-none">
                                    <ImportoEuro :centesimi="versamento.importo" />
                                </span>
                                <span class="order-4 text-right sm:order-none">
                                    <!-- Coda 1147: la compensazione non è denaro nuovo e non ha ricevuta; ha il suo avviso, se lo studio l'ha già emesso. -->
                                    <a
                                        v-if="versamento.tipo === 'compensazione' && versamento.avviso_url"
                                        :href="versamento.avviso_url"
                                        data-azione="avviso"
                                        class="inline-flex h-[30px] items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                    >
                                        {{ trans('portale.versamenti.avviso') }}
                                    </a>
                                    <a
                                        v-if="versamento.ricevuta_url"
                                        :href="versamento.ricevuta_url"
                                        data-azione="ricevuta"
                                        class="inline-flex h-[30px] items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                    >
                                        {{ trans('portale.versamenti.ricevuta') }}
                                    </a>
                                </span>
                            </div>
                        </div>
                        <VuotoNellaScheda
                            v-else
                            data-vuoto="versamenti"
                            :icona="Wallet"
                            :titolo="trans('portale.versamenti.nessuno_titolo')"
                            :testo="trans('portale.versamenti.nessuno')"
                        />
                    </div>

                    <div
                        data-riquadro="mese-per-mese"
                        class="flex h-full min-w-0 flex-col rounded-xl border border-border bg-card"
                    >
                        <div class="border-b border-border/60 px-[18px] py-3.5">
                            <h3 class="text-[15px] font-semibold text-foreground">
                                {{ trans('portale.mesi.titolo') }}
                            </h3>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                {{ trans('portale.mesi.descrizione') }}
                            </p>
                        </div>
                        <div class="flex-1 px-[18px] py-3.5">
                            <GraficoDeiMesi :mesi="posizione.mesi" />
                        </div>
                    </div>
                </section>
            </template>

            <div v-else-if="scelto !== null" data-riga="non-disponibile">
                <PosizioneNonDisponibile :motivo="motivoNonDisponibile" />
            </div>
        </div>

        <EventDetailsDialog
            v-if="promemoriaSelezionato"
            :is-open="finestraAperta"
            :evento="promemoriaSelezionato"
            portale
            @close="finestraAperta = false"
        />
        <FinestraDelBonifico
            v-if="bonificoDellaFinestra && scelto !== null"
            :open="finestraDelBonificoAperta"
            :bonifico="bonificoDellaFinestra"
            :condominio="scelto"
            :promemoria="bonificoAperto?.promemoria ?? null"
            :segnalazioni="segnalazioni"
            @update:open="finestraDelBonificoAperta = $event"
        />
        <GuidaDellaPosizione :open="guidaAperta" :piu-palazzi="piuPalazzi" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
